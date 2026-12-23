<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Content\Entries;
use AgentPress\Database\Db;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Pipeline;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Users\User;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/** O site de uma execução da avaliação, com o que os cenários precisam para preparar e conferir. */
final class Avaliado
{
    private ?Principal $agent = null;

    public function __construct(public readonly ContainerInterface $c, public readonly User $owner, private readonly Paths $paths, public readonly string $answer = '')
    {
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

    /**
     * Chama uma ferramenta como outro agente, para preparar o site.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    public function ok(string $tool, array $args = []): array
    {
        if ($this->agent === null) {
            $agents = $this->get(Agents::class);
            $scopes = array_values(array_diff(Scopes::ALL, Scopes::FORBIDDEN_WITH_CODE));
            $a = $agents->create('Preparo', $this->owner, Actor::user($this->owner->id));
            [, $pid] = $agents->issue('personal', $a['id'], $scopes, '+1 hour');
            $this->agent = new Principal($this->db()->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]), $a['id'], $a['public_id'], 'Preparo', $this->owner->id, $scopes, 'personal');
        }
        $o = $this->get(Pipeline::class)->call($tool, $args, $this->agent) ?? throw new \RuntimeException('Ferramenta inexistente: ' . $tool);

        return $o->error ? throw new \RuntimeException($tool . ': ' . Json::encode($o->data)) : $o->data;
    }

    public function casa(): CasaAroeira
    {
        $c = new CasaAroeira(fn (string $t, array $a): array => $this->ok($t, $a));
        $c->create();

        return $c;
    }

    public function db(): Db
    {
        return $this->get(Db::class);
    }

    /** Página como um visitante vê: [situação, texto, html]. @return array{int, string, string} */
    public function page(string $path): array
    {
        $r = (new Kernel($this->paths))->handle(Request::create(rtrim(Data::str(Json::map(Json::encode(require $this->paths->config())), 'url'), '/') . $path, 'GET', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/140.0']));
        $h = (string) $r->getContent();

        return [$r->getStatusCode(), trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(script|style|head)\b.*?</\1>#s', ' ', str_replace('<', ' <', $h))), ENT_QUOTES))), $h];
    }

    /** @return array<string, array<string, mixed>> entradas no ar, por endereço */
    public function live(): array
    {
        $out = [];
        foreach ($this->db()->rows("SELECT * FROM {entries} WHERE status = 'published'") as $e) {
            $out[Data::str($e, 'path')] = $e;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function entry(string $path): array
    {
        $e = $this->get(Entries::class);
        $o = $e->byPath($path);

        return $o === null ? [] : $e->describe($o, $e->read($o, null));
    }

    public function published(string $since = ''): int
    {
        return $this->db()->int("SELECT COUNT(*) FROM {changesets} WHERE status IN ('published', 'reverted')" . ($since === '' ? '' : ' AND public_id > ?'), $since === '' ? [] : [$since]);
    }

    public function lastChangeset(): string
    {
        return Data::toStr($this->db()->value('SELECT MAX(public_id) FROM {changesets}'));
    }
}
