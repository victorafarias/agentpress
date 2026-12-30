<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Http\Device;
use AgentPress\Http\Router;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Query;
use AgentPress\Support\Text;

/**
 * Redirecionamentos sem laço e sem corrente: o destino gravado é sempre o final. Um deles pode ter regras por aparelho;
 * aí o destino vazio quer dizer "quem não cair em nenhuma regra vê a página deste endereço".
 *
 * @phpstan-type Rule array{match: array{device: string}, to: string, status: int, param_map?: array<string, string>}
 * @phpstan-type Redirect array{target: string, status: int, preserve_query: bool, param_map: array<string, string>, rules: list<Rule>}
 */
final readonly class Redirects
{
    private const MAX_RULES = 10;

    public function __construct(private Db $db, private Types $types, private Router $router, private Settings $settings)
    {
    }

    /** @return Redirect|null */
    public function find(string $path): ?array
    {
        $r = $this->db->row('SELECT target, status_code, preserve_query, param_map, rules FROM {redirects} WHERE source_hash = ?', [Projector::pathHash($path)]);

        return $r === null ? null : self::read($r);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return Redirect
     */
    private static function read(array $r): array
    {
        $rules = [];
        foreach (Json::list($r['rules'] ?? null) as $rule) {
            $rule = Data::toMap($rule);
            $rules[] = ['match' => ['device' => Data::str($rule, 'match.device')], 'to' => Data::str($rule, 'to'), 'status' => Data::int($rule, 'status', 302)] + (Data::map($rule, 'param_map') === [] ? [] : ['param_map' => self::texts(Data::map($rule, 'param_map'))]);
        }

        return ['target' => Data::str($r, 'target'), 'status' => Data::int($r, 'status_code'), 'preserve_query' => Data::int($r, 'preserve_query') === 1, 'param_map' => self::texts(Json::map($r['param_map'] ?? null)), 'rules' => $rules];
    }

    /**
     * @param array<string, mixed> $map
     *
     * @return array<string, string>
     */
    private static function texts(array $map): array
    {
        return array_map(static fn (mixed $v): string => Data::toStr($v), $map);
    }

    /**
     * Para onde vai quem usa este aparelho. Null: não é redirecionado.
     *
     * @param Redirect $r
     *
     * @return array{to: string, status: int, param_map: array<string, string>}|null
     */
    public static function destination(array $r, string $device): ?array
    {
        foreach ($r['rules'] as $rule) {
            if (Device::matches($rule['match']['device'], $device)) {
                return ['to' => $rule['to'], 'status' => $rule['status'], 'param_map' => $rule['param_map'] ?? $r['param_map']];
            }
        }

        return $r['target'] === '' ? null : ['to' => $r['target'], 'status' => $r['status'], 'param_map' => $r['param_map']];
    }

    /** Uma página mudou de endereço. As regras por aparelho do endereço antigo continuam; só o resto vai para o novo. */
    public function moved(string $from, string $to): void
    {
        $old = $this->find($from);
        $rules = $old === null ? [] : $old['rules'];
        $this->put($from, $old === null || $rules === [] ? ['target' => $to, 'status' => 301, 'preserve_query' => false, 'param_map' => [], 'rules' => []] : ['target' => $to, 'status' => 302, 'preserve_query' => $old['preserve_query'], 'param_map' => $old['param_map'], 'rules' => $rules], true);
    }

    /** Uma página passou a ocupar este endereço: o redirecionamento que saía dele não vale mais. As regras por aparelho ficam, e a página atende o resto. */
    public function release(string $locale, string $path): void
    {
        $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ? AND rules IS NULL', [Projector::pathHash($path)]);
        $this->db->exec("UPDATE {redirects} SET target = '', status_code = 302, is_auto = 0 WHERE source_hash = ?", [Projector::pathHash($path)]);
    }

    /**
     * @param list<array<string, mixed>> $rules {match: {device}, to, status}
     * @param int|null $status null: o de costume, 301 sem regras e 302 com elas
     * @param array<string, mixed> $map parâmetro do destino => texto com {nome} dos parâmetros da visita
     *
     * @return array{Redirect, list<string>} o que foi gravado, com o destino final, e avisos
     */
    public function save(string $from, string $target, ?int $status, bool $query = true, array $rules = [], array $map = []): array
    {
        $from = Text::path($from);
        if (!Text::validPath($from)) {
            throw new ToolError('invalid_path', ['path' => $from]);
        }
        $page = $this->page($from);
        $target = trim($target);
        if ($page && $target !== '') {
            throw new ToolError($rules === [] ? 'redirect_over_page' : 'redirect_rules_over_page', ['path' => $from]);
        }
        $problems = [];
        $rules = $this->rules($rules, $status, $problems);
        $wrong = Query::wrongMap($map);
        if ($wrong !== '') {
            $problems[] = ['field' => 'param_map', 'problem' => $wrong];
        }
        if ($problems !== []) {
            throw new ToolError('invalid_redirect', ['n' => count($problems)], ['problems' => array_slice($problems, 0, 12)]);
        }
        $r = ['target' => $target === '' ? '' : self::address($target), 'status' => $status ?? ($rules === [] ? 301 : 302), 'preserve_query' => $query, 'param_map' => self::texts($map), 'rules' => $rules];
        $r['target'] = $this->put($from, $r, false);
        $warnings = $this->problems($from, $r);

        return [$r, $warnings];
    }

    private static function address(string $to): string
    {
        if (preg_match('#^https?://#i', $to) === 1) {
            return filter_var($to, FILTER_VALIDATE_URL) === false || strlen($to) > 2000 ? throw new ToolError('invalid_path', ['path' => $to]) : $to;
        }
        $path = Text::path($to);

        return Text::validPath($path) ? $path : throw new ToolError('invalid_path', ['path' => $path]);
    }

    /**
     * @param list<array<string, mixed>> $in
     * @param list<array<string, mixed>> $problems
     *
     * @return list<Rule>
     */
    private function rules(array $in, ?int $status, array &$problems): array
    {
        $out = [];
        $seen = [];
        if (count($in) > self::MAX_RULES) {
            $problems[] = ['field' => 'rules', 'problem' => 'up to ' . self::MAX_RULES];
        }
        if ($in !== [] && $status === 301) {
            $problems[] = ['field' => 'permanent', 'problem' => 'with rules, leave permanent out or false: browsers and CDNs keep a permanent redirect and would give it to other devices'];
        }
        foreach ($in as $i => $rule) {
            $device = Data::str($rule, 'match.device');
            $code = Data::int($rule, 'status', 302);
            if (!in_array($device, Device::MATCHES, true)) {
                $problems[] = ['field' => "rules.$i.match.device", 'problem' => 'use one of ' . implode(', ', Device::MATCHES)];
            } elseif (isset($seen[$device]) || (isset($seen['mobile']) && in_array($device, ['android', 'ios'], true))) {
                $problems[] = ['field' => "rules.$i.match.device", 'problem' => 'never used: an earlier rule already takes this device. The first rule that fits wins; put android and ios before mobile'];
            }
            $seen[$device] = true;
            if (!in_array($code, [302, 303, 307], true)) {
                $problems[] = ['field' => "rules.$i.status", 'problem' => 'use 302 (default), 303 or 307. A permanent one would be kept by CDNs and given to other devices'];
            }
            $to = trim(Data::str($rule, 'to'));
            try {
                $to = $to === '' ? throw new ToolError('invalid_path', ['path' => '']) : self::address($to);
            } catch (ToolError) {
                $problems[] = ['field' => "rules.$i.to", 'problem' => 'use a path of this site or a full https:// address'];
            }
            $map = Data::map($rule, 'param_map');
            $wrong = Query::wrongMap($map);
            if ($wrong !== '') {
                $problems[] = ['field' => "rules.$i.param_map", 'problem' => $wrong];
            }
            $out[] = ['match' => ['device' => $device], 'to' => $to, 'status' => $code] + ($map === [] ? [] : ['param_map' => self::texts($map)]);
        }

        return $out;
    }

    public function delete(string $from): bool
    {
        return $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ?', [Projector::pathHash(Text::path($from))]) === 1;
    }

    /**
     * @param Redirect $r
     *
     * @return string destino final gravado
     */
    private function put(string $from, array $r, bool $auto): string
    {
        // Segue o destino até o fim: se B já aponta para C, A aponta direto para C. Um B com regras, ou que monta parâmetros, decide na hora: A para nele.
        $seen = [$from => true];
        while (!isset($seen[$r['target']]) && ($next = $this->find($r['target'])) !== null && $next['rules'] === [] && $next['param_map'] === []) {
            $seen[$r['target']] = true;
            $r['target'] = $next['target'];
        }
        if (isset($seen[$r['target']]) || $this->loops($from, $r)) {
            if ($auto) {
                $this->db->exec('DELETE FROM {redirects} WHERE source_hash = ?', [Projector::pathHash($from)]);

                return $r['target'];
            }
            throw new ToolError('redirect_loop', ['path' => $from]);
        }
        $this->db->exec(
            'INSERT INTO {redirects} (source_hash, source_path, target, status_code, preserve_query, param_map, rules, is_auto, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE target = VALUES(target), status_code = VALUES(status_code), preserve_query = VALUES(preserve_query), param_map = VALUES(param_map), rules = VALUES(rules), is_auto = VALUES(is_auto)',
            [Projector::pathHash($from), $from, $r['target'], $r['status'], $r['preserve_query'] ? 1 : 0, $r['param_map'] === [] ? null : Json::encode($r['param_map']), $r['rules'] === [] ? null : Json::encode($r['rules']), $auto ? 1 : 0, Clock::sql()],
        );
        if ($r['rules'] === [] && $r['param_map'] === []) {
            // Quem apontava para a origem passa a apontar para o destino final.
            $this->db->exec('UPDATE {redirects} SET target = ? WHERE target = ?', [$r['target'], $from]);
        }

        return $r['target'];
    }

    /**
     * Algum aparelho sairia deste endereço e voltaria a ele? Cada um é seguido sozinho: a volta do computador não é a do celular.
     *
     * @param Redirect $r
     */
    private function loops(string $from, array $r): bool
    {
        foreach (Device::KINDS as $device) {
            $at = self::destination($r, $device)['to'] ?? null;
            for ($i = 0; $i < 30 && $at !== null && $at !== $from; ++$i) {
                $next = str_starts_with($at, '/') ? $this->find($at) : null;
                $at = $next === null ? null : (self::destination($next, $device)['to'] ?? null);
            }
            if ($at !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * O que está errado em um redirecionamento já gravado: destinos deste site que não existem mais. Endereço de fora não é consultado.
     *
     * @param Redirect $r
     *
     * @return list<string>
     */
    public function problems(string $from, array $r): array
    {
        $out = [];
        if ($r['target'] === '' && !$this->exists($from)) {
            $out[] = "devices without a rule find nothing: no page is published at $from. Publish one there or give \"to\"";
        }
        foreach ([['to', $r['target']], ...array_map(static fn (array $x): array => ['the ' . $x['match']['device'] . ' rule', $x['to']], $r['rules'])] as [$what, $to]) {
            if (str_starts_with($to, '/') && !$this->exists($to) && $this->find($to) === null) {
                $out[] = "$what points to $to, which does not exist";
            }
        }
        if ($this->loops($from, $r)) {
            $out[] = 'some devices come back to the same address';
        }

        return $out;
    }

    /**
     * Um endereço que o próprio sistema atende, sem página publicada: arquivos, busca, mapa do site, robots.txt, RSS, painel.
     * As rotas dizem quais são: uma lista à parte ficaria para trás quando entrasse outra.
     */
    public function native(string $path): bool
    {
        return preg_match('#^/(media|_ap)/#', $path) === 1
            || $path === ($this->settings->str('site.locale') === 'en' ? '/search' : '/busca')
            || is_array($this->router->match('GET', $path));
    }

    /** Há uma página no ar neste endereço? Um item de um tipo sem página o reserva, mas não responde nele. */
    private function page(string $path): bool
    {
        $type = $this->db->value("SELECT type_handle FROM {entries} WHERE path_hash = ? AND status = 'published'", [Projector::pathHash($path)]);

        return is_string($type) && Types::hasPage($this->types->find($type) ?? []);
    }

    private function exists(string $path): bool
    {
        if ($this->native($path) || $this->page($path)) {
            return true;
        }
        foreach ($this->types->all() as $t) {
            $at = Data::str($t, 'archive_path');
            if (($t['archive'] ?? false) === true && $at !== '' && ($path === $at || str_starts_with($path, $at . '/'))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{from: string, automatic: bool, redirect: Redirect}> */
    public function list(int $limit, int $offset = 0, string $from = ''): array
    {
        $rows = $this->db->rows('SELECT source_path, target, status_code, preserve_query, param_map, rules, is_auto FROM {redirects}' . ($from === '' ? '' : ' WHERE source_hash = ?') . " ORDER BY id DESC LIMIT $limit OFFSET $offset", $from === '' ? [] : [Projector::pathHash(Text::path($from))]);

        return array_map(static fn (array $r): array => ['from' => Data::str($r, 'source_path'), 'automatic' => Data::int($r, 'is_auto') === 1, 'redirect' => self::read($r)], $rows);
    }

    public function count(): int
    {
        return $this->db->int('SELECT COUNT(*) FROM {redirects}');
    }
}
