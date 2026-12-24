<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Installer\Setup;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Outcome;
use AgentPress\Mcp\Pipeline;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Security\Passwords;
use AgentPress\Users\User;
use Psr\Container\ContainerInterface;

/**
 * Uma instalação completa e descartável, com banco e pasta de dados próprios.
 * O banco vem de AP_TEST_DB (servidor:porta), usuário root, senha AP_TEST_DB_PASSWORD.
 */
final class Site
{
    public const PASSWORD = 'uma senha de teste 9';

    public ContainerInterface $c;

    public User $owner;

    public Paths $paths;

    /** @var array<string, Principal> */
    private array $principals = [];

    private static ?string $hash = null;

    private function __construct(public readonly string $database)
    {
    }

    /**
     * @param array<string, mixed> $answers
     * @param string $base pasta do site, para um servidor que já está no ar; senão, uma nova
     */
    public static function create(array $answers = [], string $url = 'https://casa.example', string $base = ''): self
    {
        $name = 'ap_teste_' . getmypid() . '_' . bin2hex(random_bytes(3));
        self::pdo()->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
        $s = new self($name);
        $root = dirname(__DIR__);
        $base = $base !== '' ? $base : sys_get_temp_dir() . '/agentpress-testes/' . $name;
        @mkdir($base . '/public/media', 0o777, true);
        $s->paths = new Paths($root, $base . '/public', $base . '/dados');
        [$host, $port] = self::server();
        $values = Setup::config($url, ['host' => $host, 'port' => $port, 'name' => $name, 'user' => 'root', 'prefix' => 'ap_'], self::password());
        [$s->c, $s->owner] = Setup::run($s->paths, $values, array_replace_recursive([
            'locale' => 'pt-BR',
            'site' => ['name' => 'Casa Aroeira', 'locale' => 'pt-BR', 'timezone' => 'America/Sao_Paulo', 'starter' => 'nenhum'],
            'account' => ['name' => 'Rita', 'email' => 'rita@example.com'],
            'password_hash' => self::$hash ??= Passwords::hash(self::PASSWORD),
            'privacy' => ['controller' => 'Casa Aroeira Ltda', 'contact' => 'rita@example.com', 'consent' => true],
        ], $answers));
        \AgentPress\Kernel\Config::write($s->paths->config(), $values);

        return $s;
    }

    /** Um site que já existe em outra pasta, como o que acabou de ser restaurado. */
    public static function open(Paths $paths, string $database): self
    {
        $s = new self($database);
        $s->paths = $paths;
        $s->c = (new Kernel($paths))->container();
        $s->owner = $s->get(\AgentPress\Users\Users::class)->owner() ?? throw new \RuntimeException('Site sem proprietário.');

        return $s;
    }

    /** Outro contêiner para o mesmo site: simula outra requisição, com conexão própria. */
    public function again(): self
    {
        $s = clone $this;
        $s->principals = [];
        $s->c = (new Kernel($this->paths))->container();

        return $s;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function get(string $class): object
    {
        return Kernel::service($this->c, $class);
    }

    public function actor(): Actor
    {
        return Actor::user($this->owner->id);
    }

    /** @param list<string>|null $scopes */
    public function agent(string $name = 'Agente', ?array $scopes = null): Principal
    {
        if (isset($this->principals[$name])) {
            return $this->principals[$name];
        }
        $agents = $this->get(Agents::class);
        $a = $agents->create($name, $this->owner, $this->actor());
        [, $pid] = $agents->issue('personal', $a['id'], $scopes ?? array_values(array_diff(Scopes::ALL, Scopes::FORBIDDEN_WITH_CODE)), '+1 day');
        $id = $this->get(\AgentPress\Database\Db::class)->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]);

        return $this->principals[$name] = new Principal($id, $a['id'], $a['public_id'], $name, $this->owner->id, $scopes ?? array_values(array_diff(Scopes::ALL, Scopes::FORBIDDEN_WITH_CODE)), 'personal');
    }

    /** @param array<string, mixed> $args */
    public function call(string $tool, array $args = [], ?Principal $as = null): Outcome
    {
        return $this->get(Pipeline::class)->call($tool, $args, $as ?? $this->agent()) ?? throw new \RuntimeException('Ferramenta inexistente: ' . $tool);
    }

    /**
     * Chama e exige sucesso.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    public function ok(string $tool, array $args = [], ?Principal $as = null): array
    {
        $o = $this->call($tool, $args, $as);
        if ($o->error) {
            throw new \RuntimeException($tool . ': ' . json_encode($o->data, JSON_UNESCAPED_UNICODE) . (str_contains((string) json_encode($o->data), 'internal_error') ? "\n" . $this->log() : ''));
        }

        return $o->data;
    }

    /** Últimas linhas do log, para entender uma falha antes de o site ser apagado. */
    public function log(int $bytes = 3000): string
    {
        $all = '';
        foreach (glob($this->paths->storage('logs') . '/*') ?: [] as $f) {
            $all .= (string) file_get_contents($f);
        }

        return substr($all, -$bytes);
    }

    public function destroy(): void
    {
        self::pdo()->exec("DROP DATABASE IF EXISTS `{$this->database}`");
        self::remove(dirname($this->paths->public));
    }

    public static function remove(string $dir): void
    {
        if (!str_contains($dir, '/agentpress-testes/') || !is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    public static function pdo(): \PDO
    {
        [$host, $port] = self::server();

        return new \PDO("mysql:host=$host;port=$port;charset=utf8mb4", 'root', self::password(), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array{string, int} */
    private static function server(): array
    {
        $s = explode(':', getenv('AP_TEST_DB') ?: 'mysql:3306');

        return [$s[0], (int) ($s[1] ?? 3306)];
    }

    private static function password(): string
    {
        return getenv('AP_TEST_DB_PASSWORD') ?: 'raiz';
    }
}
