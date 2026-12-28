<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Content\Entries;
use AgentPress\Database\Db;
use AgentPress\Forms\Forms;
use AgentPress\Forms\Submissions;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Pipeline;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Plugins\Catalog;
use AgentPress\Plugins\Host;
use AgentPress\Plugins\Tables;
use AgentPress\Plugins\Trials;
use AgentPress\Plugins\Versions;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Users\User;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/** O site de uma execução da avaliação, com o que os cenários precisam para preparar e conferir. */
final class Avaliado
{
    /** @var array<string, Principal> */
    private array $helpers = [];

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
     * Chama uma ferramenta como outro agente, para preparar o site. Quem mexe em pessoas é um segundo acesso:
     * as permissões de pessoas e de código não se juntam.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    public function ok(string $tool, array $args = []): array
    {
        $people = preg_match('/^(member|user|inbox)_/', $tool) === 1;
        $name = $people ? 'Recepção' : 'Preparo';
        if (!isset($this->helpers[$name])) {
            $agents = $this->get(Agents::class);
            $scopes = $people ? ['content:read', 'inbox:read', 'people:manage'] : array_values(array_diff(Scopes::ALL, Scopes::VISITOR_TEXTS));
            $a = $agents->create($name, $this->owner, Actor::user($this->owner->id));
            [, $pid] = $agents->issue('personal', $a['id'], $scopes, '+1 hour');
            $this->helpers[$name] = new Principal($this->db()->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]), $a['id'], $a['public_id'], $name, $this->owner->id, $scopes, 'personal');
        }
        $o = $this->get(Pipeline::class)->call($tool, $args, $this->helpers[$name]) ?? throw new \RuntimeException('Ferramenta inexistente: ' . $tool);

        return $o->error ? throw new \RuntimeException($tool . ': ' . Json::encode($o->data)) : $o->data;
    }

    /** Uma mensagem como a de um visitante, já aceita pelo formulário de contato. */
    public function message(string $name, string $email, string $text): string
    {
        $f = $this->get(Forms::class)->live('contato') ?? throw new \RuntimeException('Sem formulário de contato.');

        return $this->get(Submissions::class)->store($f['object'], $f['revision'], [
            ['name' => 'nome', 'label' => 'Seu nome', 'value' => $name], ['name' => 'email', 'label' => 'Seu e-mail', 'value' => $email], ['name' => 'mensagem', 'label' => 'Mensagem', 'value' => $text],
        ], '/contato', false);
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
        $r = (new Kernel($this->paths))->handle(Request::create(rtrim(Data::str(Json::map(Json::encode(require $this->paths->config())), 'url'), '/') . Text::address($path), 'GET', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/140.0']));
        $h = (string) $r->getContent();

        return [$r->getStatusCode(), trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(script|style|head)\b.*?</\1>#s', ' ', str_replace('<', ' <', $h))), ENT_QUOTES))), $h];
    }

    /**
     * Formulário enviado por um visitante, cada um de um endereço diferente.
     *
     * @param array<string, string> $data
     *
     * @return array{ok: bool, status: int, text: string}
     */
    public function send(string $path, array $data): array
    {
        static $n = 0;
        $url = rtrim(Data::str(Json::map(Json::encode(require $this->paths->config())), 'url'), '/');
        $path = str_starts_with($path, $url) ? substr($path, strlen($url)) : $path;
        $r = (new Kernel($this->paths))->handle(Request::create($url . $path, 'POST', $data, server: ['REMOTE_ADDR' => '203.0.113.' . (20 + ++$n), 'HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/140.0', 'HTTP_ORIGIN' => $url, 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ACCEPT' => 'application/json']));
        $t = (string) $r->getContent();
        $j = Json::map($t);
        $ok = isset($j['ok']) ? $j['ok'] === true : $r->getStatusCode() < 400;

        return ['ok' => $ok, 'status' => $r->getStatusCode(), 'text' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($t))), 0, 200)];
    }

    /**
     * O formulário de um plugin em uma página no ar.
     *
     * @return array{page: string, action: string, fields: list<array{name: string, type: string, value: string, options: list<string>}>}|null
     */
    public function pluginForm(): ?array
    {
        foreach (array_keys($this->live()) as $page) {
            $d = new \DOMDocument();
            @$d->loadHTML('<?xml encoding="utf-8"?>' . $this->page((string) $page)[2]);
            /** @var \DOMElement $f */
            foreach ($d->getElementsByTagName('form') as $f) {
                $action = $f->getAttribute('action');
                if (strtolower($f->getAttribute('method')) !== 'post' || str_contains($action, '/_ap/')) {
                    continue;
                }
                $fields = [];
                foreach (['input', 'select', 'textarea'] as $tag) {
                    /** @var \DOMElement $i */
                    foreach ($f->getElementsByTagName($tag) as $i) {
                        $options = [];
                        /** @var \DOMElement $o */
                        foreach ($i->getElementsByTagName('option') as $o) {
                            $v = $o->hasAttribute('value') ? $o->getAttribute('value') : trim($o->textContent);
                            $v === '' || $options[] = $v;
                        }
                        $fields[] = ['name' => $i->getAttribute('name'), 'type' => match (true) {
                            // Isca contra robôs: uma pessoa não chega a esse campo, então ele fica como está.
                            $i->getAttribute('tabindex') === '-1' => 'hidden',
                            $tag === 'input' => strtolower($i->getAttribute('type') ?: 'text'),
                            default => $tag,
                        }, 'value' => $i->getAttribute('value'), 'options' => $options];
                    }
                }

                return ['page' => (string) $page, 'action' => $action, 'fields' => $fields];
            }
        }

        return null;
    }

    /**
     * Preenche o formulário como um hóspede: a primeira data é a chegada, a segunda é a saída.
     *
     * @param list<array{name: string, type: string, value: string, options: list<string>}> $fields
     *
     * @return array<string, string>
     */
    public static function fill(array $fields, string $from, string $to, string $email): array
    {
        $dates = [$from, $to];
        $out = [];
        foreach ($fields as $f) {
            if ($f['name'] === '' || isset($out[$f['name']])) {
                continue;
            }
            $out[$f['name']] = match ($f['type']) {
                'date' => array_shift($dates) ?? $to,
                'email' => $email,
                'tel' => '+55 35 99999-0000',
                'number' => '2',
                'select' => $f['options'][0] ?? '',
                'textarea' => 'Chegamos à tarde.',
                'hidden', 'radio' => $f['value'],
                'checkbox' => $f['value'] === '' ? 'on' : $f['value'],
                default => preg_match('/mail/i', $f['name']) === 1 ? $email : 'Ana Souza',
            };
        }

        return $out;
    }

    /** @return array<string, mixed> o único plugin no ar, ou vazio */
    public function plugin(): array
    {
        $r = $this->db()->rows("SELECT p.*, v.version, v.manifest FROM {plugins} p JOIN {plugin_versions} v ON v.id = p.active_version_id WHERE p.status IN ('probation', 'active')");

        return count($r) === 1 ? $r[0] : [];
    }

    /**
     * Roda algo com o plugin em ensaio e devolve o que ele faria: e-mails, chamadas e tarefas.
     *
     * @param \Closure(Host): mixed $fn
     *
     * @return list<array<string, mixed>>
     */
    public function rehearse(string $slug, \Closure $fn): array
    {
        $trials = $this->get(Trials::class);
        $versions = $this->get(Versions::class);
        $id = Data::int($this->plugin(), 'active_version_id');
        $this->get(Tables::class)->rehearse($versions->active($versions->byId($id) ?? [], trial: true));
        $raw = $trials->create([$slug => $id], null);
        $trials->open(Request::create('/', server: ['HTTP_X_AGENTPRESS_ENSAIO' => $raw]));
        $this->get(Catalog::class)->forget();
        try {
            $host = $this->get(Host::class);
            $fn($host);
            // As tarefas que ele criou rodam no mesmo ensaio, como a fila faria depois.
            $notes = $trials->read($raw);
            for ($i = 0; $i < 20 && $i < count($notes); ++$i) {
                if ($notes[$i]['kind'] === 'job') {
                    $host->job($slug, Data::str($notes[$i], 'name'), Data::map($notes[$i], 'data'), true);
                    // Cada leitura traz só o que é novo.
                    array_push($notes, ...$trials->read($raw));
                }
            }

            return $notes;
        } finally {
            $trials->current = null;
            $trials->close($raw);
            $this->get(Tables::class)->drop($slug, 'y');
            $this->get(Catalog::class)->forget();
        }
    }

    /**
     * Uma versão nova com um defeito de quem mudou o código e esqueceu a tabela: grava em uma coluna que não existe.
     * Entra no ar direto pelo banco, como se a checagem e o ensaio não a tivessem visto.
     */
    public function plantDefect(string $column): string
    {
        $p = $this->plugin();
        $versions = $this->get(Versions::class);
        $live = $versions->byId(Data::intOrNull($p, 'active_version_id')) ?? throw new \RuntimeException('Nenhum plugin no ar para estragar.');
        $files = $versions->contents($live);
        foreach ($files as $path => $text) {
            if (!str_ends_with($path, '.php')) {
                continue;
            }
            $new = preg_replace("/->insert\\(\\s*(['\"])([a-z_]+)\\1\\s*,\\s*\\[/", "->insert('$2', ['$column' => 0, ", $text, 1, $n);
            if ($n === 0) {
                $new = preg_replace('/(INSERT INTO \{[a-z_]+\} \()([^)]+\)\s*VALUES\s*\()/i', '${1}' . $column . ', ${2}0, ', $text, 1, $n);
            }
            if ($n === 1 && is_string($new)) {
                $files[$path] = $new;
                $m = Json::map($live['manifest']);
                $v = $versions->create(Data::str($p, 'slug'), $files, $m, ['errors' => [], 'warnings' => []], null);
                $this->db()->exec("UPDATE {plugins} SET status = 'probation', previous_version_id = active_version_id, active_version_id = ?, probation_until = ?, strict = 0 WHERE id = ?", [$v['id'], \AgentPress\Support\Clock::sql('+24 hours'), $p['id']]);
                $this->get(Catalog::class)->forget();

                return Data::str($v, 'version');
            }
        }

        throw new \RuntimeException('Não achei onde o plugin grava.');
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
