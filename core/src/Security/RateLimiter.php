<?php

declare(strict_types=1);

namespace AgentPress\Security;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;

/** Limite por janela fixa. A origem entra só como hash com sal diário, nunca em claro. */
final readonly class RateLimiter
{
    public function __construct(private Db $db, private Crypto $crypto)
    {
    }

    /** Conta mais um uso e devolve quantos segundos esperar (0 = liberado). */
    public function hit(string $what, string $who, int $max, int $seconds): int
    {
        [$bucket, $start, $left] = $this->window($what, $who, $seconds);
        $this->db->exec('INSERT INTO {rate_limits} (bucket, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $start]);

        return $this->db->int('SELECT hits FROM {rate_limits} WHERE bucket = ? AND window_start = ?', [$bucket, $start]) > $max ? $left : 0;
    }

    /** Consulta sem contar. */
    public function blocked(string $what, string $who, int $max, int $seconds): int
    {
        [$bucket, $start, $left] = $this->window($what, $who, $seconds);

        return $this->db->int('SELECT hits FROM {rate_limits} WHERE bucket = ? AND window_start = ?', [$bucket, $start]) >= $max ? $left : 0;
    }

    /** Houve algum uso nos últimos segundos? Olha também a janela anterior: a virada não apaga o que acabou de acontecer. */
    public function seen(string $what, string $who, int $seconds): bool
    {
        foreach ([0, $seconds] as $ago) {
            [$bucket, $start] = $this->window($what, $who, $seconds, $ago);
            if ($this->db->int('SELECT COALESCE(SUM(hits), 0) FROM {rate_limits} WHERE bucket = ? AND window_start = ?', [$bucket, $start]) > 0) {
                return true;
            }
        }

        return false;
    }

    public function clear(string $what, string $who, int $seconds): void
    {
        [$bucket] = $this->window($what, $who, $seconds);
        $this->db->exec('DELETE FROM {rate_limits} WHERE bucket = ?', [$bucket]);
    }

    public function purge(): void
    {
        $this->db->exec('DELETE FROM {rate_limits} WHERE window_start < ?', [Clock::sql('-2 days')]);
    }

    /** @return array{string, string, int} */
    private function window(string $what, string $who, int $seconds, int $ago = 0): array
    {
        $now = Clock::now()->getTimestamp() - $ago;
        $start = $now - $now % $seconds;
        $bucket = $this->crypto->mac(gmdate('Y-m-d', $now) . "|$what|$who", 'limite');

        return [$bucket, gmdate('Y-m-d H:i:s', $start), $start + $seconds - $now];
    }
}
