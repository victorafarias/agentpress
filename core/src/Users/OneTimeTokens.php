<?php

declare(strict_types=1);

namespace AgentPress\Users;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;

/** Links temporários: redefinição de senha, convite, verificação, prévia e envio de arquivo. */
final readonly class OneTimeTokens
{
    public function __construct(private Db $db)
    {
    }

    /** @param array<string, mixed> $payload */
    public function issue(string $purpose, string $realm, ?int $subjectId, string $ttl, array $payload = []): string
    {
        $raw = Ids::secret();
        $this->db->insert('one_time_tokens', [
            'token_hash' => hash('sha256', $raw, true), 'purpose' => $purpose, 'realm' => $realm, 'subject_id' => $subjectId,
            'payload' => $payload === [] ? null : Json::encode($payload), 'expires_at' => Clock::sql($ttl),
        ]);

        return $raw;
    }

    /** @return array{subject_id: int|null, payload: array<string, mixed>, expires_at: string}|null */
    public function find(string $purpose, string $realm, string $raw): ?array
    {
        $r = $this->db->row('SELECT * FROM {one_time_tokens} WHERE token_hash = ? AND purpose = ? AND realm = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $raw, true), $purpose, $realm, Clock::sql()]);

        return $r === null ? null : ['subject_id' => Data::intOrNull($r, 'subject_id'), 'payload' => Json::map($r['payload'] ?? null), 'expires_at' => Data::str($r, 'expires_at')];
    }

    /**
     * Usa o token. Duas requisições ao mesmo tempo: só uma recebe o resultado.
     *
     * @return array{subject_id: int|null, payload: array<string, mixed>, expires_at: string}|null
     */
    public function consume(string $purpose, string $realm, string $raw): ?array
    {
        $found = $this->find($purpose, $realm, $raw);
        if ($found === null || $this->db->exec('UPDATE {one_time_tokens} SET used_at = ? WHERE token_hash = ? AND used_at IS NULL', [Clock::sql(), hash('sha256', $raw, true)]) !== 1) {
            return null;
        }

        return $found;
    }

    public function revoke(string $purpose, string $realm, int $subjectId): void
    {
        $this->db->exec('UPDATE {one_time_tokens} SET used_at = ? WHERE purpose = ? AND realm = ? AND subject_id = ? AND used_at IS NULL', [Clock::sql(), $purpose, $realm, $subjectId]);
    }

    public function purge(): void
    {
        $this->db->exec('DELETE FROM {one_time_tokens} WHERE expires_at < ?', [Clock::sql('-7 days')]);
    }
}
