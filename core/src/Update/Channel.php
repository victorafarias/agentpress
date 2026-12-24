<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\ToolError;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * De onde vêm as versões: o endereço de publicação ou, sem internet no servidor, dois arquivos que a pessoa põe em
 * agentpress-dados/atualizacao. Nos dois casos só vale o que estiver assinado.
 */
final readonly class Channel
{
    public const FILE = 'agentpress-atualizacao.json';
    private const MAX_PACKAGE = 40_000_000;

    public function __construct(private Paths $paths, private Settings $settings, private Keys $keys, private SafeHttp $http)
    {
    }

    public function folder(): string
    {
        $dir = $this->paths->data . '/atualizacao';
        if (!is_dir($dir)) {
            @mkdir($dir, 0o750, true);
        }

        return $dir;
    }

    /** A versão publicada, ou null se não há nenhuma mais nova. */
    public function newer(): ?Release
    {
        $file = $this->folder() . '/' . self::FILE;
        if (is_file($file)) {
            $r = $this->verify((string) file_get_contents($file), true);
            if (version_compare($r->version, Version::CURRENT, '>')) {
                return $r;
            }
        }
        $url = $this->settings->str('system.update_url');
        if ($url === '') {
            return null;
        }
        try {
            $body = $this->http->follow($url, 300_000, 15);
        } catch (FetchError $e) {
            throw new ToolError('update_unreachable', ['cause' => $e->why]);
        }
        $r = $this->verify($body);

        return version_compare($r->version, Version::CURRENT, '>') ? $r : null;
    }

    /** Confere a assinatura de um arquivo de publicação e o interpreta. */
    public function verify(string $signed, bool $local = false): Release
    {
        $s = Json::map($signed);
        if (!$this->keys->configured()) {
            throw new ToolError('update_no_keys');
        }
        $this->keys->apply(Data::maps($s, 'key_changes'));
        $text = Data::int($s, 'format') === 1 ? Keys::open($s, Keys::RELEASE, $this->keys->trusted()['main']) : null;
        $c = $text === null ? [] : Json::map($text);
        $version = Data::str($c, 'version');
        $sha = Data::str($c, 'sha256');
        if (preg_match('/^\d+\.\d+\.\d+(-(alfa|beta|rc)\.\d+)?$/D', $version) !== 1 || preg_match('/^[0-9a-f]{64}$/D', $sha) !== 1) {
            throw new ToolError('update_bad_signature');
        }
        // Quem está abaixo desta versão tem uma falha conhecida, mesmo que a publicada agora seja só de novidades.
        $safe = Data::str($c, 'secure_since');
        $notes = array_map(Data::toStr(...), Data::map($c, 'notes'));
        $file = $local ? $this->folder() . '/agentpress-' . $version . '.zip' : '';

        return new Release($version, Data::str($c, 'url'), $sha, Data::int($c, 'size'), Data::str($c, 'published_at'), $safe !== '' && version_compare(Version::CURRENT, $safe, '<'), Data::str($c, 'min_php', '8.3.0'), Data::str($c, 'plugin_api', '1.0'), $notes, $signed, $file !== '' && is_file($file) ? $file : '');
    }

    /** Baixa o pacote e confere cada byte com o que foi assinado. */
    public function fetch(Release $r, string $to): void
    {
        if ($r->size < 1 || $r->size > self::MAX_PACKAGE) {
            throw new ToolError('update_bad_package');
        }
        if ($r->localFile !== '') {
            if (!@copy($r->localFile, $to)) {
                throw new \RuntimeException('Acabou o espaço em disco.');
            }
        } else {
            try {
                $body = $this->http->follow($r->url, $r->size + 1, 120);
            } catch (FetchError $e) {
                throw new ToolError('update_unreachable', ['cause' => $e->why]);
            }
            if (file_put_contents($to, $body) !== strlen($body)) {
                throw new \RuntimeException('Acabou o espaço em disco.');
            }
        }
        if (!hash_equals($r->sha256, (string) hash_file('sha256', $to))) {
            @unlink($to);
            throw new ToolError('update_bad_package');
        }
    }
}
