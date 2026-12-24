<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Database\Db;
use AgentPress\Http\Context;
use AgentPress\Http\Https;
use AgentPress\Kernel\Config;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Users\Sessions;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recebe o que o script de coleta manda. Nada do que chega é confiável: o endereço é conferido com o site,
 * a origem vira etiqueta curta, e robôs, abuso e a própria equipe ficam de fora.
 * Sem consentimento, só soma 1 à página vista no dia, sem cookie nem identificador.
 */
final readonly class Collector
{
    private const IDLE = '-30 minutes';

    /** Um aviso de saída não pode declarar mais que isto de atenção. */
    private const MAX_ENGAGED = 1_800_000;

    public function __construct(
        private Db $db,
        private Settings $settings,
        private Config $config,
        private Consent $consent,
        private Goals $goals,
        private PagePaths $paths,
        private Days $days,
        private RateLimiter $limits,
        private Context $ctx,
    ) {
    }

    /** @param array<string, mixed> $in */
    public function receive(Request $r, Response $res, array $in): void
    {
        if (!$this->settings->bool('analytics.enabled') || UserAgent::isBot((string) $r->headers->get('User-Agent')) || $r->cookies->has(Sessions::cookieName('panel', $r))) {
            return;
        }
        if (!str_starts_with(Data::str($in, 'p'), '/')) {
            return;
        }
        if ($this->limits->hit('coleta', Https::ip($r), 240, 60) > 0) {
            return;
        }
        $allowed = $this->consent->choice($r)['statistics'] ?? false;
        $kind = Data::str($in, 'k');
        if ($kind === 'anon' || !$allowed) {
            // Quem perdeu o consentimento no meio do caminho (texto do aviso mudou) ainda conta como página vista.
            if (in_array($kind, ['anon', 'view'], true) && $this->settings->bool('analytics.count_without_consent')) {
                $this->anonymous(Data::str($in, 'p'));
            }

            return;
        }
        match ($kind) {
            'view' => $this->view($r, $res, $in),
            'leave' => $this->leave($r, $res, $in),
            'click' => $this->reach($r, $res, 'click', self::address(Data::str($in, 'h')), null, Data::str($in, 'p')),
            // Nome com dois-pontos é de formulário ou plugin e só o servidor registra.
            'event' => $this->reach($r, $res, 'event', (string) preg_replace('/[^a-z0-9_-]/', '', strtolower(Data::str($in, 'n'))), self::amount($in['v'] ?? null), Data::str($in, 'p')),
            default => null,
        };
    }

    /**
     * Ponto de entrada para o que acontece no servidor: envio de formulário ("form:contato")
     * e evento de plugin ("reservas:confirmada"). Sem consentimento ou sem sessão, não registra nada.
     */
    public function serverEvent(string $name, ?float $value = null): void
    {
        $r = $this->ctx->request;
        if (!$this->settings->bool('analytics.enabled') || ($this->consent->choice($r)['statistics'] ?? false) !== true) {
            return;
        }
        $from = parse_url((string) $r->headers->get('Referer'), PHP_URL_PATH);
        $base = $this->config->basePath();
        $path = is_string($from) ? ($base !== '' && str_starts_with($from, $base) ? substr($from, strlen($base)) : $from) : $this->ctx->path;
        $this->reach($r, null, 'event', $name, $value, $path);
    }

    private function anonymous(string $path): void
    {
        $id = $this->paths->known($path);
        if ($id !== null) {
            $this->db->exec('INSERT INTO {an_anonymous_daily} (day, path_id, views) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE views = views + 1', [$this->days->today(), $id]);
        }
    }

    /** @param array<string, mixed> $in */
    private function view(Request $r, Response $res, array $in): void
    {
        $path = Data::str($in, 'p');
        $page = $this->paths->known($path);
        $pathId = $page ?? $this->paths->missing($path);
        if ($pathId === null) {
            return;
        }
        $utm = array_map(static fn (mixed $v): string => mb_substr(Data::toStr($v), 0, 200), Data::map($in, 'u'));
        $origin = Attribution::from($utm, mb_substr(Data::str($in, 'r'), 0, 500), $r->getHost());
        $now = Clock::sql();
        $s = $this->session($r);
        if ($s !== null && $utm !== [] && [Data::str($s, 'source'), Data::str($s, 'medium'), Data::strOrNull($s, 'campaign')] !== [$origin['source'], $origin['medium'], $origin['campaign']]) {
            // Voltou por outra campanha: é outra visita, com outra origem.
            $s = null;
        }
        $this->db->tx(function () use ($s, $r, $res, $in, $origin, $pathId, $page, $path, $now): void {
            if ($s === null) {
                $known = self::cookieId($r, Consent::VISITOR);
                $visitor = $known ?? random_bytes(16);
                $first = $known === null || (str_ends_with((string) $r->cookies->get(Consent::VISITOR), '.0') && $this->db->value('SELECT 1 FROM {an_sessions} WHERE visitor_id = ? LIMIT 1', [$known]) === null);
                $sid = random_bytes(16);
                $l = strtolower(substr(Data::str($in, 'l'), 0, 10));
                $this->db->insert('an_sessions', [
                    'id' => $sid, 'visitor_id' => $visitor, 'is_new' => $first ? 1 : 0, 'started_at' => $now, 'last_seen_at' => $now,
                    'entry_path_id' => $pathId, 'exit_path_id' => $pathId, 'language' => preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,6})?$/D', $l) === 1 ? $l : null, 'pageviews' => $page === null ? 0 : 1,
                ] + $origin + UserAgent::parse((string) $r->headers->get('User-Agent')));
                $res->headers->setCookie($this->consent->cookie($r, Consent::VISITOR, bin2hex($visitor), '+180 days'));
            } else {
                $sid = Data::str($s, 'id');
                $this->db->exec('UPDATE {an_sessions} SET last_seen_at = ?, exit_path_id = ?, pageviews = LEAST(65000, pageviews + ?) WHERE id = ?', [$now, $pathId, $page === null ? 0 : 1, $sid]);
            }
            $this->db->insert('an_events', ['session_id' => $sid, 'occurred_at' => $now, 'kind' => $page === null ? 'not_found' : 'pageview', 'path_id' => $pathId]);
            $this->keep($r, $res, $sid);
            if ($page !== null) {
                $this->score($sid, 'visit', Text::path($path), null, $pathId);
            }
        });
    }

    /** @param array<string, mixed> $in */
    private function leave(Request $r, Response $res, array $in): void
    {
        $path = $this->paths->known(Data::str($in, 'p'));
        if ($path === null) {
            return;
        }
        $s = $this->session($r);
        $ms = max(0, min(self::MAX_ENGAGED, Data::int($in, 'e')));
        if ($s !== null && $ms > 0) {
            $sid = Data::str($s, 'id');
            $this->db->exec('UPDATE {an_sessions} SET last_seen_at = ?, engaged_ms = engaged_ms + ? WHERE id = ?', [Clock::sql(), $ms, $sid]);
            $this->db->exec("UPDATE {an_events} SET engaged_ms = COALESCE(engaged_ms, 0) + ? WHERE session_id = ? AND path_id = ? AND kind = 'pageview' ORDER BY id DESC LIMIT 1", [$ms, $sid, $path]);
            $this->keep($r, $res, $sid);
        }
        $device = in_array(UserAgent::parse((string) $r->headers->get('User-Agent'))['device'], ['mobile', 'tablet'], true) ? 'mobile' : 'desktop';
        foreach (Data::map($in, 'm') as $metric => $v) {
            if (is_numeric($v) && Vitals::valid($metric, (float) $v)) {
                $this->db->exec('INSERT INTO {an_vitals_daily} (day, path_id, device, metric, bucket, samples) VALUES (?, ?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE samples = samples + 1', [$this->days->today(), $path, $device, $metric, Vitals::bucket($metric, (float) $v)]);
            }
        }
    }

    /** Algo que pode ser meta: clique ou evento. O que não é meta não é guardado. */
    private function reach(Request $r, ?Response $res, string $kind, string $what, ?float $value, string $path): void
    {
        $s = $what === '' ? null : $this->session($r);
        $pathId = $s === null ? null : $this->paths->known($path);
        if ($s !== null && $pathId !== null) {
            $sid = Data::str($s, 'id');
            $this->db->tx(fn () => $this->score($sid, $kind, $what, $value, $pathId));
            if ($res !== null) {
                $this->keep($r, $res, $sid);
            }
        }
    }

    private function score(string $sid, string $kind, string $what, ?float $value, int $pathId): void
    {
        foreach ($this->goals->hit($kind, $what) as $g) {
            // Trava a sessão: dois avisos simultâneos não contam a mesma meta duas vezes.
            $this->db->row('SELECT id FROM {an_sessions} WHERE id = ? FOR UPDATE', [$sid]);
            if ($g['once'] && $this->db->value("SELECT 1 FROM {an_events} WHERE session_id = ? AND kind = 'goal' AND name = ? LIMIT 1", [$sid, $g['handle']]) !== null) {
                continue;
            }
            $this->db->insert('an_events', ['session_id' => $sid, 'occurred_at' => Clock::sql(), 'kind' => 'goal', 'path_id' => $pathId, 'name' => $g['handle'], 'value' => $g['value'] ?? $value]);
            $this->db->exec('UPDATE {an_sessions} SET goals = LEAST(65000, goals + 1), last_seen_at = ? WHERE id = ?', [Clock::sql(), $sid]);
        }
    }

    /** @return array<string, mixed>|null */
    private function session(Request $r): ?array
    {
        $visitor = self::cookieId($r, Consent::VISITOR);
        if ($visitor === null) {
            return null;
        }
        $id = self::cookieId($r, Consent::SESSION);
        $since = Clock::sql(self::IDLE);
        $q = 'SELECT id, source, medium, campaign FROM {an_sessions} WHERE visitor_id = ? AND last_seen_at > ?';

        // Sem o cookie da sessão, ele venceu ou a resposta anterior ainda não chegou: a visita recente da mesma pessoa decide.
        return ($id === null ? null : $this->db->row($q . ' AND id = ?', [$visitor, $since, $id])) ?? $this->db->row($q . ' ORDER BY started_at DESC LIMIT 1', [$visitor, $since]);
    }

    private function keep(Request $r, Response $res, string $sid): void
    {
        $res->headers->setCookie($this->consent->cookie($r, Consent::SESSION, bin2hex($sid), '+30 minutes'));
    }

    private static function cookieId(Request $r, string $name): ?string
    {
        $v = $r->cookies->get($name);

        return is_string($v) && preg_match('/^([0-9a-f]{32})(\.0)?$/D', $v, $m) === 1 ? (string) hex2bin($m[1]) : null;
    }

    /** Destino do clique sem o que vem depois de ? ou #: ali costuma haver dado pessoal. */
    private static function address(string $h): string
    {
        return mb_substr((string) preg_replace('/[?#].*$/s', '', trim($h)), 0, 200);
    }

    private static function amount(mixed $v): ?float
    {
        return is_numeric($v) && abs((float) $v) < 1e9 ? round((float) $v, 2) : null;
    }
}
