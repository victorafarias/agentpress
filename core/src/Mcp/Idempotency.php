<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Repetição segura: a mesma chave devolve o primeiro resultado, inclusive quando as chamadas chegam juntas. */
final readonly class Idempotency
{
    /** Depois disso, supõe que o processo que reservou a chave morreu. */
    private const STALE = 120;

    public function __construct(private Db $db)
    {
    }

    /**
     * Reserva a chave. Devolve o resultado guardado, ou o carimbo da reserva para usar em store().
     *
     * @return array<string, mixed>|string
     */
    public function claim(int $tokenId, string $key, string $requestHash): array|string
    {
        $k = hash('sha256', $key, true);
        for ($i = 0; $i < 60; ++$i) {
            $now = Clock::sql();
            $mine = $this->db->exec(
                'INSERT IGNORE INTO {idempotency_keys} (token_id, key_hash, request_hash, response, created_at, expires_at) VALUES (?, ?, ?, NULL, ?, ?)',
                [$tokenId, $k, $requestHash, $now, Clock::sql('+1 day')],
            ) === 1;
            if ($mine) {
                return $now;
            }
            $r = $this->db->row('SELECT * FROM {idempotency_keys} WHERE token_id = ? AND key_hash = ?', [$tokenId, $k]);
            if ($r === null) {
                continue;
            }
            if (!hash_equals(Data::str($r, 'request_hash'), $requestHash)) {
                throw new ToolError('idempotency_mismatch');
            }
            if (is_string($r['response'] ?? null)) {
                return Json::map($r['response']) + ['replayed' => true];
            }
            $old = Data::str($r, 'created_at');
            if ($old < Clock::sql('-' . self::STALE . ' seconds')
                && $this->db->exec('UPDATE {idempotency_keys} SET created_at = ? WHERE token_id = ? AND key_hash = ? AND created_at = ? AND response IS NULL', [$now, $tokenId, $k, $old]) === 1) {
                return $now;
            }
            usleep(150_000);
        }
        throw new ToolError('idempotency_in_progress');
    }

    /** @param array<string, mixed> $response */
    public function store(int $tokenId, string $key, string $stamp, array $response): void
    {
        $n = $this->db->exec(
            'UPDATE {idempotency_keys} SET response = ? WHERE token_id = ? AND key_hash = ? AND created_at = ? AND response IS NULL',
            [Json::encode((object) $response), $tokenId, hash('sha256', $key, true), $stamp],
        );
        if ($n !== 1) {
            // Outra chamada assumiu a chave: desfaz esta transação para não agir duas vezes.
            throw new ToolError('idempotency_in_progress');
        }
    }

    public function release(int $tokenId, string $key, string $stamp): void
    {
        $this->db->exec('DELETE FROM {idempotency_keys} WHERE token_id = ? AND key_hash = ? AND created_at = ? AND response IS NULL', [$tokenId, hash('sha256', $key, true), $stamp]);
    }
}
