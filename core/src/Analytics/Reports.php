<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Content\Changeset;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Projector;
use AgentPress\Database\Db;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/**
 * Consulta dos indicadores. O painel e a ferramenta analytics_query passam por aqui,
 * então mostram o mesmo número.
 */
final readonly class Reports
{
    /** relatório => dimensão do resumo diário */
    public const BREAKDOWNS = ['entry_pages' => 'entry', 'sources' => 'source', 'campaigns' => 'campaign', 'referrers' => 'referrer', 'devices' => 'device', 'browsers' => 'browser', 'systems' => 'os'];

    public function __construct(private Db $db, private Days $days, private Summaries $summaries, private Settings $settings, private ObjectStore $store, private Goals $goals)
    {
    }

    /**
     * Totais do período. "pageviews" conta todas as páginas vistas; sessões e o resto, só de quem aceitou estatísticas.
     *
     * @return array{sessions: int, visitors: int|null, new_visitors: int, engaged_sessions: int, engagement_rate: float|null, pageviews: int, pageviews_with_consent: int, consent_rate: float|null, pages_per_session: float|null, avg_engaged_seconds: int|null, goals: int, goal_value: float}
     */
    public function overview(string $from, string $to): array
    {
        $this->summaries->refresh();
        $r = $this->db->row("SELECT SUM(sessions) AS sessions, SUM(new_visitors) AS new_visitors, SUM(engaged_sessions) AS engaged, SUM(pageviews) AS pageviews, SUM(engaged_ms) AS ms, SUM(goals) AS goals, SUM(goal_value) AS goal_value FROM {an_daily} WHERE dimension = 'total' AND day BETWEEN ? AND ?", [$from, $to]) ?? [];
        $anonymous = $this->db->int('SELECT SUM(views) FROM {an_anonymous_daily} WHERE day BETWEEN ? AND ?', [$from, $to]);
        $sessions = Data::int($r, 'sessions');
        $seen = Data::int($r, 'pageviews');
        $all = $seen + $anonymous;

        return [
            'sessions' => $sessions, 'visitors' => $this->visitors($from, $to), 'new_visitors' => Data::int($r, 'new_visitors'), 'engaged_sessions' => Data::int($r, 'engaged'),
            'engagement_rate' => $sessions === 0 ? null : round(Data::int($r, 'engaged') / $sessions, 3), 'pageviews' => $all, 'pageviews_with_consent' => $seen,
            'consent_rate' => $all === 0 || !$this->settings->bool('analytics.count_without_consent') ? null : round($seen / $all, 3),
            'pages_per_session' => $sessions === 0 ? null : round($seen / $sessions, 1), 'avg_engaged_seconds' => $sessions === 0 ? null : (int) round(Data::int($r, 'ms') / $sessions / 1000),
            'goals' => Data::int($r, 'goals'), 'goal_value' => round(Data::float($r, 'goal_value'), 2),
        ];
    }

    /** Pessoas diferentes no período. Só existe enquanto há eventos brutos: somar os dias contaria a mesma pessoa várias vezes. */
    public function visitors(string $from, string $to): ?int
    {
        return $from < $this->summaries->rawFrom() ? null
            : $this->db->int('SELECT COUNT(DISTINCT visitor_id) FROM {an_sessions} WHERE started_at >= ? AND started_at < ?', [$this->days->start($from), $this->days->start(Days::add($to, 1))]);
    }

    /** @return list<array{day: string, sessions: int, engaged_sessions: int, pageviews: int, goals: int}> um item por dia, com zero onde não houve visita */
    public function byDay(string $from, string $to): array
    {
        $this->summaries->refresh();
        $rows = [];
        foreach ($this->db->rows("SELECT day, sessions, engaged_sessions, pageviews, goals FROM {an_daily} WHERE dimension = 'total' AND day BETWEEN ? AND ?", [$from, $to]) as $r) {
            $rows[Data::str($r, 'day')] = $r;
        }
        $anonymous = [];
        foreach ($this->db->rows('SELECT day, SUM(views) AS n FROM {an_anonymous_daily} WHERE day BETWEEN ? AND ? GROUP BY day', [$from, $to]) as $r) {
            $anonymous[Data::str($r, 'day')] = Data::int($r, 'n');
        }

        return array_map(static fn (string $d): array => ['day' => $d, 'sessions' => Data::int($rows[$d] ?? [], 'sessions'), 'engaged_sessions' => Data::int($rows[$d] ?? [], 'engaged_sessions'), 'pageviews' => Data::int($rows[$d] ?? [], 'pageviews') + ($anonymous[$d] ?? 0), 'goals' => Data::int($rows[$d] ?? [], 'goals')], Days::between($from, $to));
    }

    /**
     * Páginas por visualização, somando quem aceitou e quem não aceitou estatísticas.
     *
     * @param list<string> $only só estes endereços
     *
     * @return list<array{path: string, title: string, pageviews: int, sessions: int, avg_engaged_seconds: int|null, goals: int}>
     */
    public function pages(string $from, string $to, int $limit, array $only = []): array
    {
        $this->summaries->refresh();
        $in = $only === [] ? '' : ' WHERE path IN (' . implode(',', array_fill(0, count($only), '?')) . ')';
        $rows = $this->db->rows("SELECT path, SUM(seen) + SUM(anon) AS views, SUM(seen) AS seen, SUM(sessions) AS sessions, SUM(ms) AS ms, SUM(goals) AS goals FROM (
            SELECT dimension_value AS path, pageviews AS seen, 0 AS anon, sessions, engaged_ms AS ms, goals FROM {an_daily} WHERE dimension = 'page' AND day BETWEEN ? AND ?
            UNION ALL SELECT p.path, 0, a.views, 0, 0, 0 FROM {an_anonymous_daily} a JOIN {an_paths} p ON p.id = a.path_id WHERE a.day BETWEEN ? AND ?) x$in GROUP BY path ORDER BY views DESC, path LIMIT $limit", [$from, $to, $from, $to, ...$only]);

        return array_map(fn (array $r): array => [
            'path' => Data::str($r, 'path'), 'title' => $this->title(Data::str($r, 'path')), 'pageviews' => Data::int($r, 'views'), 'sessions' => Data::int($r, 'sessions'),
            'avg_engaged_seconds' => Data::int($r, 'seen') === 0 ? null : (int) round(Data::int($r, 'ms') / Data::int($r, 'seen') / 1000), 'goals' => Data::int($r, 'goals'),
        ], $rows);
    }

    /** @return list<array{value: string, sessions: int, engagement_rate: float|null, pageviews: int, goals: int}> */
    public function breakdown(string $report, string $from, string $to, int $limit): array
    {
        $this->summaries->refresh();
        $rows = $this->db->rows("SELECT dimension_value AS v, SUM(sessions) AS sessions, SUM(engaged_sessions) AS engaged, SUM(pageviews) AS pageviews, SUM(goals) AS goals FROM {an_daily} WHERE dimension = ? AND day BETWEEN ? AND ? GROUP BY dimension_hash, dimension_value ORDER BY sessions DESC, v LIMIT $limit", [self::BREAKDOWNS[$report] ?? '', $from, $to]);

        return array_map(static fn (array $r): array => ['value' => Data::str($r, 'v'), 'sessions' => Data::int($r, 'sessions'), 'engagement_rate' => Data::int($r, 'sessions') === 0 ? null : round(Data::int($r, 'engaged') / Data::int($r, 'sessions'), 3), 'pageviews' => Data::int($r, 'pageviews'), 'goals' => Data::int($r, 'goals')], $rows);
    }

    /** @return list<array{goal: string, label: string, times: int, sessions: int, value: float}> todas as metas atuais, mesmo com zero, e as antigas que tiveram resultado */
    public function goals(string $from, string $to): array
    {
        $this->summaries->refresh();
        $names = $this->goals->names();
        $out = [];
        foreach ($this->db->rows("SELECT dimension_value AS v, SUM(goals) AS n, SUM(sessions) AS sessions, SUM(goal_value) AS value FROM {an_daily} WHERE dimension = 'goal' AND day BETWEEN ? AND ? GROUP BY dimension_hash, dimension_value ORDER BY n DESC, v", [$from, $to]) as $r) {
            $h = Data::str($r, 'v');
            $out[$h] = ['goal' => $h, 'label' => $names[$h] ?? $h, 'times' => Data::int($r, 'n'), 'sessions' => Data::int($r, 'sessions'), 'value' => round(Data::float($r, 'value'), 2)];
        }
        foreach ($names as $h => $label) {
            $out[$h] ??= ['goal' => (string) $h, 'label' => $label, 'times' => 0, 'sessions' => 0, 'value' => 0.0];
        }

        return array_values($out);
    }

    /** @return list<array{path: string, times: int, sessions: int}> endereços que não existem e foram procurados */
    public function notFound(string $from, string $to, int $limit): array
    {
        $this->summaries->refresh();

        return array_map(static fn (array $r): array => ['path' => Data::str($r, 'v'), 'times' => Data::int($r, 'n'), 'sessions' => Data::int($r, 'sessions')], $this->db->rows("SELECT dimension_value AS v, SUM(pageviews) AS n, SUM(sessions) AS sessions FROM {an_daily} WHERE dimension = 'not_found' AND day BETWEEN ? AND ? GROUP BY dimension_hash, dimension_value ORDER BY n DESC, v LIMIT $limit", [$from, $to]));
    }

    /**
     * Velocidade em 75% das visitas, por aparelho.
     *
     * @return array<string, array<string, array{p75: float, rating: string, samples: int}>> aparelho => medida => resultado
     */
    public function speed(string $from, string $to, ?string $path = null): array
    {
        $where = $path === null ? '' : ' AND path_id = (SELECT id FROM {an_paths} WHERE path_hash = ?)';

        return self::percentiles($this->db->rows("SELECT device, metric, bucket, SUM(samples) AS n FROM {an_vitals_daily} WHERE day BETWEEN ? AND ?$where GROUP BY device, metric, bucket", [$from, $to, ...($path === null ? [] : [Projector::pathHash(Text::path($path))])]));
    }

    /**
     * As páginas com mais medições, cada uma com os dois aparelhos.
     *
     * @return list<array{path: string, title: string, samples: int, devices: array<string, array<string, array{p75: float, rating: string, samples: int}>>}>
     */
    public function speedByPage(string $from, string $to, int $limit): array
    {
        $out = [];
        foreach ($this->db->rows("SELECT v.path_id, p.path, SUM(v.samples) AS n FROM {an_vitals_daily} v JOIN {an_paths} p ON p.id = v.path_id WHERE v.day BETWEEN ? AND ? AND v.metric = 'ttfb' GROUP BY v.path_id, p.path ORDER BY n DESC, p.path LIMIT $limit", [$from, $to]) as $r) {
            $rows = $this->db->rows('SELECT device, metric, bucket, SUM(samples) AS n FROM {an_vitals_daily} WHERE day BETWEEN ? AND ? AND path_id = ? GROUP BY device, metric, bucket', [$from, $to, $r['path_id']]);
            $out[] = ['path' => Data::str($r, 'path'), 'title' => $this->title(Data::str($r, 'path')), 'samples' => Data::int($r, 'n'), 'devices' => self::percentiles($rows)];
        }

        return $out;
    }

    /**
     * Sete dias antes e sete depois da publicação, sem o próprio dia. Mostra o que mudou, não prova a causa.
     *
     * @return array<string, mixed>
     */
    public function around(Changeset $c): array
    {
        if ($c->publishedAt === null) {
            return ['published' => false];
        }
        $day = $this->days->of($c->publishedAt);
        $yesterday = Days::add($this->days->today(), -1);
        $after = max(0, min(7, Days::count($day, $yesterday) - 1));
        $paths = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $p = Data::str($r->payload, 'path');
            if ($p !== '' && isset($r->payload['type'])) {
                $paths[] = $p;
            }
        }
        $paths = array_slice(array_values(array_unique($paths)), 0, 50);
        $side = function (string $from, string $to) use ($paths): array {
            $n = max(1, Days::count($from, $to));
            $o = $this->overview($from, $to);
            $v = 0;
            foreach ($paths === [] ? [] : $this->pages($from, $to, 50, $paths) as $p) {
                $v += $p['pageviews'];
            }

            return ['from' => $from, 'to' => $to, 'sessions_per_day' => round($o['sessions'] / $n, 1), 'pageviews_per_day' => round($o['pageviews'] / $n, 1), 'engagement_rate' => $o['engagement_rate'], 'goals_per_day' => round($o['goals'] / $n, 1)] + ($paths === [] ? [] : ['changed_pages_pageviews_per_day' => round($v / $n, 1)]);
        };

        return ['published' => true, 'day' => $day, 'days_after' => $after, 'before' => $side(Days::add($day, -7), Days::add($day, -1)), 'after' => $after === 0 ? null : $side(Days::add($day, 1), Days::add($day, $after)), 'changed_pages' => $paths];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, array<string, array{p75: float, rating: string, samples: int}>>
     */
    private static function percentiles(array $rows): array
    {
        $b = [];
        foreach ($rows as $r) {
            $b[Data::str($r, 'device')][Data::str($r, 'metric')][Data::int($r, 'bucket')] = Data::int($r, 'n');
        }
        $out = [];
        foreach (['mobile', 'desktop'] as $device) {
            foreach (array_keys(Vitals::LIMITS) as $metric) {
                $v = Vitals::percentile($metric, $b[$device][$metric] ?? []);
                if ($v !== null) {
                    $out[$device][$metric] = ['p75' => $v, 'rating' => Vitals::rating($metric, $v), 'samples' => array_sum($b[$device][$metric] ?? [])];
                }
            }
        }

        return $out;
    }

    private function title(string $path): string
    {
        $t = Data::toStr($this->db->value('SELECT title FROM {entries} WHERE path_hash = ?', [Projector::pathHash($path)]));
        foreach ($t === '' ? $this->store->all('content_type') : [] as $type) {
            if (Data::str($type, 'archive_path') === $path) {
                return Data::str($type, 'label_plural');
            }
        }

        return $t;
    }
}
