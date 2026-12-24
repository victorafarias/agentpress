<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Analytics\Days;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Ensaio: o site chama a si mesmo com a versão candidata valendo só naquelas chamadas.
 * Nada do que ela faz ali chega às tabelas de verdade, a outros sistemas ou à caixa de alguém.
 */
class Rehearsal
{
    private const TOTAL_SECONDS = 60;
    private const MAX_STEPS = 45;

    private float $end = 0.0;
    /** Como o servidor alcança a si mesmo: pelo endereço público ou pela própria máquina. */
    private ?string $route = null;

    public function __construct(private readonly Trials $trials, private readonly Config $config, private readonly Settings $settings, private readonly Db $db, private readonly Days $days)
    {
    }

    /**
     * @param array<string, ActivePlugin> $candidates
     * @param list<string> $off plugins que o pacote desliga
     * @param list<string> $pages endereços a conferir além dos mais vistos
     *
     * @return array{ok: bool, blocked: bool, steps: list<array<string, mixed>>, summaries: array<string, array<string, mixed>>}
     */
    public function run(array $candidates, array $off, ?int $changesetId, array $pages = []): array
    {
        $this->end = microtime(true) + self::TOTAL_SECONDS;
        $raw = $this->trials->create(array_fill_keys($off, 0) + array_map(static fn (ActivePlugin $p): int => $p->versionId, $candidates), $changesetId);
        $steps = [];
        $summaries = [];
        try {
            foreach ($candidates as $slug => $p) {
                $first = $this->step($raw, $candidates, 'load ' . $slug, 'POST', '/_ap/ensaio', Json::encode(['step' => 'load', 'plugin' => $slug]), 'application/json');
                if ($first['reached'] === false) {
                    $this->settings->setInternal('loopback', 'blocked');

                    return ['ok' => true, 'blocked' => true, 'steps' => [], 'summaries' => []];
                }
                $body = Json::map($first['body']);
                $summary = Data::map($body, 'summary');
                foreach ([...Data::strings($body, 'conflicts'), ...self::mismatch($p, $summary)] as $c) {
                    $first['step'] = ['ok' => false, 'problems' => [...Data::maps($first['step'], 'problems'), ['message' => $c]]] + $first['step'];
                }
                $steps[] = $first['step'];
                $summaries[$slug] = $summary;
                if (!$first['step']['ok']) {
                    // Se nem carrega, os outros passos só repetiriam o mesmo erro.
                    return ['ok' => false, 'blocked' => false, 'steps' => $steps, 'summaries' => $summaries];
                }
            }
            foreach ($this->plan($candidates, $summaries, $pages) as $x) {
                if (microtime(true) > $this->end || count($steps) >= self::MAX_STEPS) {
                    $steps[] = ['step' => 'remaining steps', 'ok' => true, 'skipped' => 'time limit reached'];
                    break;
                }
                $r = $this->step($raw, $candidates, ...$x['call']);
                $steps[] = self::expect($r['step'], $r['body'], $r['status'], $x['expect'] ?? []);
            }
        } finally {
            $this->trials->close($raw);
        }

        return ['ok' => array_filter($steps, static fn (array $s): bool => $s['ok'] !== true) === [], 'blocked' => false, 'steps' => $steps, 'summaries' => $summaries];
    }

    /**
     * @param array<string, ActivePlugin> $candidates
     * @param array<string, array<string, mixed>> $summaries
     * @param list<string> $pages
     *
     * @return list<array{call: array{string, string, string, 3?: string, 4?: string}, expect?: array<string, mixed>}>
     */
    private function plan(array $candidates, array $summaries, array $pages): array
    {
        $out = [];
        $top = $this->db->column("SELECT p.path FROM {an_anonymous_daily} d JOIN {an_paths} p ON p.id = d.path_id JOIN {entries} e ON e.path = p.path AND e.status = 'published' WHERE d.day >= ? GROUP BY p.path ORDER BY SUM(d.views) DESC LIMIT 4", [Days::add($this->days->today(), -30)]);
        foreach (array_slice(array_unique(['/', ...$pages, ...array_map(Data::toStr(...), $top)]), 0, 10) as $path) {
            $out[] = ['call' => ['page ' . $path, 'GET', $path]];
        }
        foreach ($candidates as $slug => $p) {
            foreach ($p->componentNames() as $c) {
                $out[] = ['call' => ["component $slug/$c", 'POST', '/_ap/ensaio', Json::encode(['step' => 'component', 'plugin' => $slug, 'name' => "$slug/$c"]), 'application/json']];
            }
            $declared = Data::maps($p->manifest, 'rehearse');
            $tested = array_column($declared, 'route');
            foreach (Data::strings($summaries[$slug] ?? [], 'routes') as $r) {
                if (str_starts_with($r, 'GET ') && !str_contains($r, '{') && !in_array($r, $tested, true)) {
                    $out[] = ['call' => ['route ' . $r, 'GET', substr($r, 4)]];
                }
            }
            foreach ($declared as $d) {
                $data = Data::map($d, 'data');
                $expect = Data::map($d, 'expect');
                if (Data::str($d, 'route') !== '') {
                    [$method, $path] = explode(' ', Data::str($d, 'route') . ' /', 3);
                    $json = Data::bool($d, 'json');
                    $out[] = ['call' => ['route ' . Data::str($d, 'route'), $method, $method === 'GET' && $data !== [] ? $path . '?' . http_build_query($data) : $path, $method === 'GET' ? '' : ($json ? Json::encode((object) $data) : http_build_query($data)), $json ? 'application/json' : 'application/x-www-form-urlencoded'], 'expect' => $expect];
                    continue;
                }
                foreach (['event', 'job', 'schedule', 'tool'] as $k) {
                    if (Data::str($d, $k) !== '') {
                        $out[] = ['call' => ["$k " . Data::str($d, $k), 'POST', '/_ap/ensaio', Json::encode(['step' => $k, 'plugin' => $slug, 'name' => Data::str($d, $k), 'data' => (object) $data]), 'application/json'], 'expect' => $expect];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Ferramentas e componentes declarados precisam ser os que o código registra.
     *
     * @param array<string, mixed> $summary
     *
     * @return list<string>
     */
    private static function mismatch(ActivePlugin $p, array $summary): array
    {
        $out = [];
        $has = array_map(static fn (array $t): string => substr(Data::str($t, 'name'), strlen($p->mcpName(''))), Data::maps($summary, 'tools'));
        foreach (array_diff($has, Data::strings($p->manifest, 'tools')) as $t) {
            $out[] = "the tool \"$t\" is registered but missing from \"tools\" in plugin.json";
        }
        foreach (array_diff(Data::strings($p->manifest, 'tools'), $has) as $t) {
            $out[] = "plugin.json lists the tool \"$t\", but plugin.php does not register it";
        }
        foreach (array_diff(Data::strings($summary, 'component_data'), $p->componentNames()) as $c) {
            $out[] = "component(\"$c\") has no folder components/$c with component.json";
        }

        return $out;
    }

    /**
     * @param array<string, ActivePlugin> $candidates
     *
     * @return array{step: array<string, mixed>, status: int, body: string, reached: bool}
     */
    private function step(string $raw, array $candidates, string $name, string $method, string $path, string $body = '', string $type = ''): array
    {
        $t = microtime(true);
        [$status, $text] = $this->call($raw, $method, $path, $body, $type);
        $notes = $this->trials->read($raw);
        $kinds = array_column($notes, 'kind');
        $problems = $effects = $warnings = [];
        foreach ($notes as $n) {
            $kind = Data::str($n, 'kind');
            // Outro plugin do site pode falhar no meio do ensaio: o defeito não é da candidata.
            if ($kind === 'failure' && isset($candidates[Data::str($n, 'slug')])) {
                $problems[] = self::problem($n);
            } elseif ($kind === 'warning') {
                $warnings[] = array_intersect_key($n, ['message' => 1, 'file' => 1, 'line' => 1]);
            } elseif ($kind === 'echo') {
                $warnings[] = ['message' => 'text printed with echo was discarded: ' . Data::str($n, 'text')];
            } elseif (!in_array($kind, ['started', 'done', 'failure'], true)) {
                $effects[] = $n;
            }
        }
        $internal = $path === '/_ap/ensaio';
        if ($internal && in_array('started', $kinds, true) && !in_array('done', $kinds, true) && $problems === []) {
            $problems[] = ['message' => 'the process ended without a word: exit, die, or a crash in PHP itself', 'kind' => 'exit'];
        }
        if ($problems === [] && $status >= 500) {
            $problems[] = ['message' => "HTTP $status"];
        } elseif ($problems === [] && $status === 0) {
            $problems[] = ['message' => 'no answer within the time limit'];
        }
        $answer = $internal ? Json::map($text) : [];
        if (is_string($answer['error'] ?? null)) {
            $problems[] = array_filter(['message' => $answer['error'], 'line' => Data::int($answer, 'line')]);
        }
        foreach (['handlers' => 0, 'found' => false] as $k => $none) {
            if (array_key_exists($k, $answer) && $answer[$k] === $none) {
                $problems[] = ['message' => 'nothing with this name is registered in plugin.php'];
            }
        }
        $out = ['step' => $name, 'ok' => $problems === []] + ($internal ? [] : ['status' => $status]) + ['ms' => (int) ((microtime(true) - $t) * 1000)];
        if ($problems !== []) {
            $out['problems'] = $problems;
        }
        if ($warnings !== []) {
            $out['warnings'] = array_slice($warnings, 0, 5);
        }
        if ($effects !== []) {
            // Em ensaio nada disto aconteceu de verdade: serve para o agente conferir o que o plugin faria.
            $out['would_do'] = array_slice($effects, 0, 10);
        }
        if (isset($answer['result'])) {
            $out['result'] = $answer['result'];
        }

        return ['step' => $out, 'status' => $status, 'body' => $text, 'reached' => !$internal || in_array('started', $kinds, true)];
    }

    /**
     * @param array<string, mixed> $n
     *
     * @return array<string, mixed>
     */
    private static function problem(array $n): array
    {
        $kind = Data::str($n, 'kind_of');
        $message = Data::str($n, 'message') !== '' ? Data::str($n, 'message') : ($kind === 'integrity' ? 'the file on disk is not the one that was saved' : 'the plugin ended the process (exit or die)');

        return array_filter(['message' => $message, 'kind' => $kind, 'file' => $n['file'] ?? null, 'line' => $n['line'] ?? null, 'while' => $n['point'] ?? null], static fn (mixed $v): bool => $v !== null && $v !== '');
    }

    /**
     * @param array<string, mixed> $step
     * @param array<string, mixed> $expect
     *
     * @return array<string, mixed>
     */
    private static function expect(array $step, string $body, int $status, array $expect): array
    {
        $problems = [];
        if (isset($expect['status']) && Data::int($expect, 'status') !== $status) {
            $problems[] = ['message' => 'expected status ' . Data::int($expect, 'status') . ', got ' . $status, 'answer' => mb_strcut(trim((string) preg_replace('/\s+/', ' ', strip_tags($body))), 0, 400)];
        }
        $contains = Data::str($expect, 'contains');
        if ($contains !== '' && !str_contains(html_entity_decode($body, ENT_QUOTES), $contains) && !str_contains(Json::encode($step['would_do'] ?? []), trim(Json::encode($contains), '"'))) {
            $problems[] = ['message' => "expected to find \"$contains\"", 'answer' => mb_strcut(trim((string) preg_replace('/\s+/', ' ', strip_tags($body))), 0, 400)];
        }
        if ($problems !== []) {
            $step['ok'] = false;
            $step['problems'] = [...Data::maps($step, 'problems'), ...$problems];
        }

        return $step;
    }

    /**
     * Depois de ativar: a página inicial de verdade, sem autorização de ensaio.
     *
     * @return int|null situação HTTP, ou nulo se o servidor não alcança a si mesmo
     */
    public function visit(string $path = '/'): ?int
    {
        $this->end = microtime(true) + 15;
        [$status] = $this->call('', 'GET', $path . '?_=' . bin2hex(random_bytes(3)), '', '');

        return $status === 0 ? null : $status;
    }

    /** @return array{int, string} */
    protected function call(string $raw, string $method, string $path, string $body, string $type): array
    {
        $routes = $this->route !== null ? [$this->route] : array_values(array_unique([$this->settings->internal('loopback') === 'local' ? 'local' : 'public', 'public', 'local']));
        foreach ($routes as $route) {
            [$status, $text] = $this->http($route, $raw, $method, $path, $body, $type);
            if ($status > 0 || $this->route !== null) {
                break;
            }
        }
        if ($this->route === null && $status > 0) {
            $this->route = $route;
            if ($this->settings->internal('loopback') !== $route) {
                $this->settings->setInternal('loopback', $route);
            }
        }

        return [$status, $text];
    }

    /** @return array{int, string} */
    private function http(string $route, string $raw, string $method, string $path, string $body, string $type): array
    {
        $url = $this->config->url() . $path;
        $h = curl_init($url);
        if ($h === false) {
            return [0, ''];
        }
        $left = (int) max(3, min(20, $this->end - microtime(true)));
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method === '' ? 'GET' : $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $left, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'AgentPress-Ensaio', CURLOPT_PROXY => '',
            CURLOPT_HTTPHEADER => array_values(array_filter([$raw === '' ? '' : Trials::HEADER . ': ' . $raw, $type === '' ? '' : 'Content-Type: ' . $type, 'Accept: text/html, application/json;q=0.9', 'Sec-Fetch-Site: same-origin', 'Accept-Encoding: identity'], static fn (string $l): bool => $l !== '')),
        ]);
        if ($method !== 'GET') {
            curl_setopt($h, CURLOPT_POSTFIELDS, $body);
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https') ? 443 : 80);
        // Em contêiner, a porta publicada não existe do lado de dentro.
        $inside = getenv('AGENTPRESS_LOOPBACK');
        if (is_string($inside) && $inside !== '') {
            curl_setopt($h, CURLOPT_CONNECT_TO, ["$host:$port:$inside"]);
        } elseif ($route === 'local') {
            // Hospedagens que não deixam o servidor sair e voltar pelo endereço público costumam aceitar pela própria máquina,
            // onde o certificado pode ser outro. A conversa não sai do servidor.
            curl_setopt($h, CURLOPT_CONNECT_TO, ["$host:$port:127.0.0.1:$port"]);
            curl_setopt($h, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($h, CURLOPT_SSL_VERIFYHOST, 0);
        }
        $r = curl_exec($h);

        return [(int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), is_string($r) ? $r : ''];
    }
}
