<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Conteúdo de agentpress-dados/config.php: banco, chave de cifragem e endereço do site. */
final readonly class Config
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values)
    {
    }

    public static function load(string $file): ?self
    {
        if (!is_file($file)) {
            return null;
        }
        $v = require $file;

        return is_array($v) && Data::str($v, 'chave') !== '' ? new self(Data::toMap($v)) : null;
    }

    /** @param array<string, mixed> $values */
    public static function write(string $file, array $values): void
    {
        $php = "<?php\n// Criado pelo instalador do AgentPress. Contém segredos: nunca publique nem envie este arquivo.\nreturn "
            . var_export($values, true) . ";\n";
        $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $php) === false || !@chmod($tmp, 0o600) || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('Não foi possível gravar ' . $file);
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    public function key(): string
    {
        $k = base64_decode(Data::str($this->values, 'chave'), true);
        if ($k === false || strlen($k) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('A chave em config.php é inválida.');
        }

        return $k;
    }

    /** Endereço público, sem barra no fim. Ex.: https://exemplo.com.br */
    public function url(): string
    {
        return rtrim(Data::str($this->values, 'url'), '/');
    }

    /** Subpasta em que o site está, sem barra no fim. Vazio na raiz do domínio. */
    public function basePath(): string
    {
        return rtrim((string) parse_url($this->url(), PHP_URL_PATH), '/');
    }

    /** Link para uma página deste site, a partir do caminho dela. */
    public function href(string $path): string
    {
        return $this->basePath() . Text::address($path);
    }

    /** O endereço oficial de uma página, por inteiro: para buscadores, e-mails e agentes. */
    public function page(string $path): string
    {
        return $this->url() . Text::address($path);
    }

    public function host(): string
    {
        return (string) parse_url($this->url(), PHP_URL_HOST);
    }

    public function prefix(): string
    {
        return Data::str($this->values, 'banco.prefixo', 'ap_');
    }

    /** @return array{host: string, port: int, name: string, user: string, password: string, socket: string} */
    public function database(): array
    {
        return [
            'host' => Data::str($this->values, 'banco.servidor', 'localhost'),
            'port' => Data::int($this->values, 'banco.porta', 3306),
            'name' => Data::str($this->values, 'banco.nome'),
            'user' => Data::str($this->values, 'banco.usuario'),
            'password' => Data::str($this->values, 'banco.senha'),
            'socket' => Data::str($this->values, 'banco.socket'),
        ];
    }

    public function cronToken(): string
    {
        return Data::str($this->values, 'cron');
    }

    public function dev(): bool
    {
        return getenv('AGENTPRESS_ENV') === 'dev';
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }
}
