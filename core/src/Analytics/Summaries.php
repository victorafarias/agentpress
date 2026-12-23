<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Database\Db;
use AgentPress\Database\LockBusy;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\System\DailyTask;

/**
 * Resumo por dia, que é o que o painel e os agentes leem. Cada dia é refeito por inteiro a partir dos
 * eventos brutos, então rodar de novo dá o mesmo número. Depois do prazo, os brutos saem e o resumo fica.
 */
final readonly class Summaries implements DailyTask
{
    /** Dimensões tiradas da sessão: nome => expressão SQL. */
    private const FROM_SESSION = [
        'source' => "CONCAT(s.source, ' / ', s.medium)", 'campaign' => 's.campaign', 'referrer' => 's.referrer_host',
        'device' => 's.device', 'browser' => 's.browser', 'os' => 's.os', 'entry' => 'e.path',
    ];

    /** Uma visita engajada durou 10 segundos de atenção, viu duas páginas ou atingiu uma meta. */
    private const ENGAGED = 'SUM(s.engaged_ms >= 10000 OR s.pageviews >= 2 OR s.goals > 0)';

    private const FRESH_SECONDS = 300;

    private const COLUMNS = ['visitors', 'new_visitors', 'sessions', 'engaged_sessions', 'pageviews', 'engaged_ms', 'goals', 'goal_value'];

    public function __construct(private Db $db, private Settings $settings, private Days $days)
    {
    }

    public function daily(): void
    {
        // Os dois últimos dias completos de novo: uma visita que atravessa a meia-noite termina no dia seguinte.
        $today = $this->days->today();
        foreach ([-2, -1, 0] as $n) {
            $this->recompute(Days::add($today, $n));
        }
        $this->mark($today);
        $this->purge();
    }

    /** Antes de ler: refaz o dia corrente, no máximo uma vez a cada cinco minutos, e os dias que ficaram para trás. */
    public function refresh(bool $force = false): void
    {
        $state = Data::toMap($this->settings->internal('an_fresh'));
        $now = Clock::now()->getTimestamp();
        $today = $this->days->today();
        $last = Data::str($state, 'day', $today);
        if (!$force && $last === $today && Data::int($state, 'at') > $now - self::FRESH_SECONDS) {
            return;
        }
        try {
            $this->db->lock('an-resumo', 0, function () use ($last, $today): void {
                for ($d = max($last, $this->rawFrom()); $d <= $today; $d = Days::add($d, 1)) {
                    $this->recompute($d);
                }
                $this->mark($today);
            });
        } catch (LockBusy) {
            // Outra pessoa abriu o painel agora e já está refazendo: o número de cinco minutos atrás serve.
        }
    }

    /** Primeiro dia com os eventos brutos completos. Antes dele só existe o resumo. */
    public function rawFrom(): string
    {
        $limit = Days::add($this->days->today(), -$this->settings->int('analytics.retention_days'));

        return max($limit, Data::toStr($this->settings->internal('an_raw_from')));
    }

    public function recompute(string $day): void
    {
        if ($day < $this->rawFrom()) {
            // Os eventos desse dia já saíram: refazer apagaria o resumo.
            return;
        }
        $range = [$this->days->start($day), $this->days->start(Days::add($day, 1))];
        /** @var array<string, array<string, array<string, int|float>>> $out */
        $out = [];
        $add = static function (string $dim, string $value, array $row) use (&$out): void {
            foreach (self::COLUMNS as $c) {
                $out[$dim][$value][$c] = ($out[$dim][$value][$c] ?? 0) + ($c === 'goal_value' ? Data::float($row, $c) : Data::int($row, $c));
            }
        };
        $people = 'COUNT(DISTINCT s.visitor_id) AS visitors, COUNT(DISTINCT IF(s.is_new = 1, s.visitor_id, NULL)) AS new_visitors, COUNT(*) AS sessions, ' . self::ENGAGED . ' AS engaged_sessions, SUM(s.engaged_ms) AS engaged_ms';
        $acts = "SUM(v.kind = 'pageview') AS pageviews, SUM(v.kind = 'goal') AS goals, SUM(IF(v.kind = 'goal', COALESCE(v.value, 0), 0)) AS goal_value";
        $sessions = 'FROM {an_sessions} s JOIN {an_paths} e ON e.id = s.entry_path_id WHERE s.started_at >= ? AND s.started_at < ?';
        $events = 'FROM {an_events} v JOIN {an_sessions} s ON s.id = v.session_id JOIN {an_paths} e ON e.id = s.entry_path_id WHERE v.occurred_at >= ? AND v.occurred_at < ?';
        foreach ([$people . ' ' . $sessions, $acts . ' ' . $events] as $q) {
            $add('total', '', $this->db->row('SELECT ' . $q, $range) ?? []);
        }
        foreach (self::FROM_SESSION as $dim => $expr) {
            foreach ([$people . ' ' . $sessions, $acts . ' ' . $events] as $q) {
                foreach ($this->db->rows("SELECT $expr AS v0, $q AND $expr IS NOT NULL GROUP BY v0", $range) as $r) {
                    $add($dim, Data::str($r, 'v0'), $r);
                }
            }
        }
        $by = static fn (string $what, string $kinds): string => "SELECT $what AS v0, COUNT(DISTINCT s.visitor_id) AS visitors, COUNT(DISTINCT v.session_id) AS sessions, SUM(v.engaged_ms) AS engaged_ms, $acts FROM {an_events} v JOIN {an_sessions} s ON s.id = v.session_id JOIN {an_paths} p ON p.id = v.path_id WHERE v.occurred_at >= ? AND v.occurred_at < ? AND v.kind IN ($kinds) GROUP BY v0";
        foreach ([['page', $by('p.path', "'pageview','goal'")], ['goal', $by('v.name', "'goal'")]] as [$dim, $q]) {
            foreach ($this->db->rows($q, $range) as $r) {
                $add($dim, Data::str($r, 'v0'), $r);
            }
        }
        foreach ($this->db->rows("SELECT p.path AS v0, COUNT(*) AS pageviews, COUNT(DISTINCT v.session_id) AS sessions FROM {an_events} v JOIN {an_paths} p ON p.id = v.path_id WHERE v.occurred_at >= ? AND v.occurred_at < ? AND v.kind = 'not_found' GROUP BY p.path", $range) as $r) {
            $add('not_found', Data::str($r, 'v0'), $r);
        }
        $this->write($day, $out);
    }

    /** @param array<string, array<string, array<string, int|float>>> $out */
    private function write(string $day, array $out): void
    {
        $params = [];
        foreach ($out as $dim => $values) {
            foreach ($values as $value => $row) {
                if (array_sum($row) > 0) {
                    $params[] = [$day, $dim, hash('xxh128', (string) $value, true), (string) $value, ...array_map(static fn (string $c): int|float => $row[$c] ?? 0, self::COLUMNS)];
                }
            }
        }
        $this->db->tx(function () use ($day, $params): void {
            $this->db->exec('DELETE FROM {an_daily} WHERE day = ?', [$day]);
            foreach (array_chunk($params, 200) as $chunk) {
                $this->db->exec('INSERT INTO {an_daily} (day, dimension, dimension_hash, dimension_value, ' . implode(', ', self::COLUMNS) . ') VALUES ' . implode(', ', array_fill(0, count($chunk), '(?' . str_repeat(', ?', 3 + count(self::COLUMNS)) . ')')), array_merge(...$chunk));
            }
        });
    }

    /** Apaga os eventos brutos vencidos, em lotes, e o registro de consentimento com mais de dois anos. */
    public function purge(): void
    {
        $from = $this->rawFrom();
        $cut = $this->days->start($from);
        $this->settings->setInternal('an_raw_from', $from);
        foreach (['an_events' => 'occurred_at', 'an_sessions' => 'started_at'] as $table => $column) {
            do {
                $n = $this->db->exec("DELETE FROM {{$table}} WHERE $column < ? LIMIT 5000", [$cut]);
            } while ($n === 5000);
        }
        $this->db->exec('DELETE FROM {consents} WHERE decided_at < ?', [Clock::sql('-24 months')]);
        // Endereços que só existiam nos eventos apagados.
        $this->db->exec('DELETE p FROM {an_paths} p LEFT JOIN (SELECT path_id FROM {an_events} UNION SELECT entry_path_id FROM {an_sessions} UNION SELECT exit_path_id FROM {an_sessions} UNION SELECT path_id FROM {an_anonymous_daily} UNION SELECT path_id FROM {an_vitals_daily}) u ON u.path_id = p.id WHERE u.path_id IS NULL AND p.object_id IS NULL');
    }

    private function mark(string $day): void
    {
        $this->settings->setInternal('an_fresh', ['day' => $day, 'at' => Clock::now()->getTimestamp()]);
    }
}
