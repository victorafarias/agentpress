<?php

declare(strict_types=1);

namespace AgentPress\Backup;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\ToolError;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\System\DailyTask;

/**
 * Cópias de segurança: um arquivo .tar com o banco, as imagens e os plugins. Leva a chave que decifra os segredos
 * do site, senão ele não voltaria inteiro. Por isso o arquivo só sai pelo painel, para o proprietário.
 */
final readonly class Backups implements DailyTask
{
    public const FORMAT = 1;

    /** Quantas guardar de cada origem. As pedidas por pessoas nunca são apagadas sozinhas. */
    private const KEEP = ['agent' => 3, 'update' => 2];
    private const MAX_BY_PEOPLE = 10;

    private const PARTS = ['estado.json', 'lista.txt', 'conferencia.sha256', 'banco.jsonl.gz', 'copia.tar', 'trava'];

    public function __construct(private Paths $paths, private Config $config, private Dump $dump, private Queue $queue, private Settings $settings, private AuditLog $audit)
    {
    }

    /**
     * Agenda uma cópia.
     *
     * @return array{job_id: string, backup_id: string}
     */
    public function request(string $kind, Actor $by): array
    {
        if ($kind === 'user' && count(array_filter($this->all(), static fn (array $b): bool => $b['kind'] === 'user')) >= self::MAX_BY_PEOPLE) {
            throw new ToolError('backup_limit', ['n' => self::MAX_BY_PEOPLE]);
        }
        foreach (glob($this->dir() . '/*/estado.json') ?: [] as $f) {
            if ((int) filemtime($f) > time() - 600) {
                throw new ToolError('backup_running');
            }
        }
        $this->checkSpace(true);
        $id = self::newId();
        $job = $this->queue->push(BackupJob::type(), ['id' => $id, 'kind' => $kind]);
        $this->audit->write($by, 'system.backup_requested', 'ok', ['backup' => $id]);

        return ['job_id' => $job, 'backup_id' => $id];
    }

    public static function newId(): string
    {
        // A parte sorteada impede adivinhar o endereço, se a pasta de dados estiver exposta por engano.
        return Clock::now()->format('Ymd-His') . '-' . bin2hex(random_bytes(6));
    }

    /**
     * Avança a cópia até acabar o tempo. Pode ser chamada de novo, em outro processo, e continua de onde parou.
     *
     * @param \Closure(int): void|null $progress
     *
     * @return array{id: string, kind: string, version: string, created_at: string, size: int, files: int, rows: int, media: bool}|null nulo se ainda falta
     */
    public function build(string $id, string $kind, bool $media, float $seconds, ?\Closure $progress = null): ?array
    {
        if (($done = $this->find($id)) !== null) {
            return $done;
        }
        $end = microtime(true) + $seconds;
        $work = $this->paths->storage('copias/' . $id);
        $lock = fopen($work . '/trava', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return null;
        }
        $out = null;
        try {
            $s = Json::map(@file_get_contents($work . '/estado.json') ?: '');
            if ($s === []) {
                $s = $this->start($work, $media);
            }
            $files = file($work . '/lista.txt', FILE_IGNORE_NEW_LINES) ?: [];
            $out = fopen($work . '/copia.tar', 'c+b');
            $sums = fopen($work . '/conferencia.sha256', 'c+b');
            if ($out === false || $sums === false) {
                throw new \RuntimeException('Não foi possível gravar a cópia.');
            }
            // O que passou do último estado gravado pode estar pela metade.
            ftruncate($out, max(0, Data::int($s, 'at')));
            fseek($out, 0, SEEK_END);
            ftruncate($sums, max(0, Data::int($s, 'sums')));
            fseek($sums, 0, SEEK_END);
            for ($i = Data::int($s, 'i'); $i < count($files); ++$i) {
                $source = $this->source($files[$i]);
                if (is_file($source)) {
                    fwrite($sums, Tar::addFile($out, $files[$i], $source) . '  ' . $files[$i] . "\n");
                }
                if ($i % 50 === 0 || microtime(true) > $end) {
                    $s = ['i' => $i + 1, 'at' => ftell($out), 'sums' => ftell($sums)] + $s;
                    self::save($work . '/estado.json', $s);
                    if ($progress !== null) {
                        $progress(10 + (int) (85 * ($i + 1) / count($files)));
                    }
                    if (microtime(true) > $end) {
                        return null;
                    }
                }
            }
            fflush($sums);
            fclose($sums);
            Tar::addFile($out, 'conferencia.sha256', $work . '/conferencia.sha256');
            Tar::finish($out);
            $size = (int) ftell($out);
            fclose($out);
            $out = null;
            chmod($work . '/copia.tar', 0o600);
            $file = $this->dir() . '/' . $id . '.tar';
            rename($work . '/copia.tar', $file);
            $info = ['id' => $id, 'kind' => $kind, 'version' => Version::CURRENT, 'created_at' => Clock::sql(), 'size' => $size, 'files' => count($files), 'rows' => Data::int($s, 'rows'), 'media' => $media];
            self::save($this->dir() . '/' . $id . '.json', $info);
        } finally {
            if (is_resource($out)) {
                fclose($out);
            }
            fclose($lock);
        }
        $this->clean($id);
        $this->rotate($kind);

        return $info;
    }

    /** @return array<string, mixed> */
    private function start(string $work, bool $media): array
    {
        $this->checkSpace($media);
        $db = $this->dump->write($work . '/banco.jsonl.gz');
        $list = [];
        foreach (self::roots($this->paths, $media) as $root => $dir) {
            foreach (self::walk($dir) as $f) {
                // As folhas de estilo prontas são refeitas quando a página é montada.
                if (!str_starts_with($root . '/' . $f, 'media/_estilo/') && !str_contains($f, "\n") && Tar::fits($root . '/' . $f)) {
                    $list[] = $root . '/' . $f;
                }
            }
        }
        file_put_contents($work . '/lista.txt', implode("\n", $list));
        $out = fopen($work . '/copia.tar', 'wb');
        if ($out === false) {
            throw new \RuntimeException('Não foi possível gravar a cópia.');
        }
        @chmod($work . '/copia.tar', 0o600);
        Tar::addText($out, 'site.json', Json::encode([
            'format' => self::FORMAT, 'version' => Version::CURRENT, 'created_at' => Clock::iso(Clock::sql()), 'name' => $this->settings->str('site.name'), 'url' => $this->config->url(),
            'media' => $media, 'key' => base64_encode($this->config->key()),
        ], JSON_PRETTY_PRINT));
        $sum = Tar::addFile($out, 'banco.jsonl.gz', $work . '/banco.jsonl.gz') . "  banco.jsonl.gz\n";
        fflush($out);
        $s = ['i' => 0, 'at' => ftell($out), 'sums' => strlen($sum), 'rows' => $db['rows']];
        fclose($out);
        file_put_contents($work . '/conferencia.sha256', $sum);
        self::save($work . '/estado.json', $s);
        @unlink($work . '/banco.jsonl.gz');

        return $s;
    }

    private function source(string $name): string
    {
        [$root, $file] = explode('/', $name, 2);

        return self::roots($this->paths)[$root] . '/' . $file;
    }

    /**
     * Pastas com o que não se refaz: código dos plugins, arquivos que eles guardam e imagens, públicas e de membros.
     *
     * @return array<string, string> nome na cópia => pasta
     */
    public static function roots(Paths $paths, bool $media = true): array
    {
        return ['plugins' => $paths->plugins(), 'arquivos' => $paths->storage('plugins/arquivos')] + ($media ? ['media' => $paths->media(), 'restrita' => $paths->storage('media-restrita')] : []);
    }

    /** @return \Generator<string> caminhos relativos de arquivos */
    private static function walk(string $dir): \Generator
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            if ($f->isFile() && !$f->isLink()) {
                yield substr(str_replace('\\', '/', $f->getPathname()), strlen($dir) + 1);
            }
        }
    }

    private function checkSpace(bool $media): void
    {
        $free = function_exists('disk_free_space') ? @disk_free_space($this->dir()) : false;
        if ($free === false) {
            // Muitas hospedagens não informam. Se faltar espaço, a cópia para com erro e nada mais é afetado.
            return;
        }
        $need = 20_000_000;
        foreach (self::roots($this->paths, $media) as $dir) {
            foreach (self::walk($dir) as $f) {
                $need += (int) @filesize($dir . '/' . $f);
            }
        }
        if ($need > $free) {
            throw new ToolError('backup_no_space', ['need' => intdiv($need, 1_000_000), 'free' => (int) ($free / 1_000_000)]);
        }
    }

    /** @return list<array{id: string, kind: string, version: string, created_at: string, size: int, files: int, rows: int, media: bool}> da mais nova para a mais antiga */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.json') ?: [] as $f) {
            $b = Json::map((string) file_get_contents($f));
            $id = basename($f, '.json');
            if (is_file($this->dir() . '/' . $id . '.tar')) {
                $out[] = ['id' => $id, 'kind' => Data::str($b, 'kind'), 'version' => Data::str($b, 'version'), 'created_at' => Data::str($b, 'created_at'), 'size' => Data::int($b, 'size'), 'files' => Data::int($b, 'files'), 'rows' => Data::int($b, 'rows'), 'media' => Data::bool($b, 'media', true)];
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp($b['id'], $a['id']));

        return $out;
    }

    /** @return array{id: string, kind: string, version: string, created_at: string, size: int, files: int, rows: int, media: bool}|null */
    public function find(string $id): ?array
    {
        return array_values(array_filter($this->all(), static fn (array $b): bool => $b['id'] === $id))[0] ?? null;
    }

    public function file(string $id): ?string
    {
        return $this->find($id) === null ? null : $this->dir() . '/' . $id . '.tar';
    }

    public function delete(string $id): bool
    {
        $f = $this->file($id);
        if ($f === null) {
            return false;
        }

        return @unlink($f) && @unlink($this->dir() . '/' . $id . '.json');
    }

    /**
     * Recebe um arquivo que estava em outra pasta, como o que acabou de ser restaurado.
     *
     * @param array{version: string, created_at: string, media: bool} $info
     */
    public function adopt(string $file, array $info): void
    {
        if (dirname($file) === $this->dir()) {
            return;
        }
        $id = self::newId();
        if (@rename($file, $this->dir() . '/' . $id . '.tar')) {
            @chmod($this->dir() . '/' . $id . '.tar', 0o600);
            $made = strtotime($info['created_at']);
            self::save($this->dir() . '/' . $id . '.json', ['id' => $id, 'kind' => 'user', 'version' => $info['version'], 'created_at' => gmdate('Y-m-d H:i:s', $made === false ? time() : $made), 'size' => (int) filesize($this->dir() . '/' . $id . '.tar'), 'media' => $info['media']]);
        }
    }

    private function rotate(string $kind): void
    {
        $same = array_values(array_filter($this->all(), static fn (array $b): bool => $b['kind'] === $kind));
        foreach (array_slice($same, self::KEEP[$kind] ?? PHP_INT_MAX) as $old) {
            $this->delete($old['id']);
        }
    }

    /** Cópias que pararam no meio e ninguém retomou. */
    public function daily(): void
    {
        foreach (glob($this->dir() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            if ((int) filemtime($d) < time() - 86_400) {
                $this->clean(basename($d));
            }
        }
    }

    private function clean(string $id): void
    {
        foreach (self::PARTS as $f) {
            @unlink($this->dir() . '/' . $id . '/' . $f);
        }
        @rmdir($this->dir() . '/' . $id);
    }

    private function dir(): string
    {
        return $this->paths->storage('copias');
    }

    /** @param array<string, mixed> $v */
    private static function save(string $file, array $v): void
    {
        $tmp = $file . '.tmp';
        if (file_put_contents($tmp, Json::encode($v)) === false || !rename($tmp, $file)) {
            throw new \RuntimeException('Acabou o espaço em disco.');
        }
    }
}
