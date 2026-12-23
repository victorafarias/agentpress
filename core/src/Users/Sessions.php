<?php

declare(strict_types=1);

namespace AgentPress\Users;

use AgentPress\Database\Db;
use AgentPress\Http\Https;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sessões no banco. O cookie leva um valor aleatório; o banco guarda só o hash dele. */
final readonly class Sessions
{
    private const LIMITS = ['panel' => ['idle' => '-8 hours', 'max' => '+7 days'], 'member' => ['idle' => '-30 days', 'max' => '+90 days']];

    public function __construct(private Db $db)
    {
    }

    public static function cookieName(string $realm, Request $r): string
    {
        return (Https::secure($r) ? '__Host-' : '') . ($realm === 'panel' ? 'ap_painel' : 'ap_membro');
    }

    public function current(string $realm, Request $r): ?Session
    {
        $raw = $r->cookies->get(self::cookieName($realm, $r));
        if (!is_string($raw) || strlen($raw) !== 43) {
            return null;
        }
        $hash = hash('sha256', $raw, true);
        $now = Clock::sql();
        $row = $this->db->row('SELECT * FROM {sessions} WHERE id_hash = ? AND realm = ? AND expires_at > ? AND last_seen_at > ?', [$hash, $realm, $now, Clock::sql(self::LIMITS[$realm]['idle'] ?? '-1 hour')]);
        if ($row === null) {
            return null;
        }
        if (Data::str($row, 'last_seen_at') < Clock::sql('-1 minute')) {
            $this->db->update('sessions', ['last_seen_at' => $now], ['id_hash' => $hash]);
        }

        return new Session($hash, $realm, Data::int($row, 'subject_id'), Json::map($row['data'] ?? null), Data::strOrNull($row, 'reauth_at'), Data::str($row, 'created_at'));
    }

    /** @param array<string, mixed> $data */
    public function open(string $realm, int $subjectId, array $data, Request $r, Response $s, bool $reauth = true): Session
    {
        $raw = Ids::secret();
        $hash = hash('sha256', $raw, true);
        $now = Clock::sql();
        $max = self::LIMITS[$realm]['max'] ?? '+1 day';
        $this->db->insert('sessions', [
            'id_hash' => $hash, 'realm' => $realm, 'subject_id' => $subjectId, 'data' => Json::encode((object) $data),
            'reauth_at' => $reauth ? $now : null, 'created_at' => $now, 'last_seen_at' => $now, 'expires_at' => Clock::sql($max),
        ]);
        $s->headers->setCookie(Cookie::create(self::cookieName($realm, $r), $raw, $realm === 'panel' ? 0 : Clock::now()->modify($max), '/', null, Https::secure($r), true, false, $realm === 'panel' ? Cookie::SAMESITE_STRICT : Cookie::SAMESITE_LAX));

        return new Session($hash, $realm, $subjectId, $data, $reauth ? $now : null, $now);
    }

    /** @param array<string, mixed> $data */
    public function save(Session $s, array $data, bool $reauth = false): void
    {
        $this->db->update('sessions', ['data' => Json::encode((object) $data)] + ($reauth ? ['reauth_at' => Clock::sql()] : []), ['id_hash' => $s->idHash]);
    }

    public function close(Session $session, Request $r, Response $s): void
    {
        $this->db->exec('DELETE FROM {sessions} WHERE id_hash = ?', [$session->idHash]);
        $s->headers->clearCookie(self::cookieName($session->realm, $r), '/', null, Https::secure($r), true, $session->realm === 'panel' ? Cookie::SAMESITE_STRICT : Cookie::SAMESITE_LAX);
    }

    /** Encerra as sessões da pessoa, menos a informada. */
    public function closeAll(string $realm, int $subjectId, ?Session $except = null): int
    {
        return $this->db->exec('DELETE FROM {sessions} WHERE realm = ? AND subject_id = ? AND id_hash <> ?', [$realm, $subjectId, $except === null ? '' : $except->idHash]);
    }

    public function purge(): void
    {
        $this->db->exec('DELETE FROM {sessions} WHERE expires_at < ?', [Clock::sql()]);
    }
}
