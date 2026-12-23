<?php

declare(strict_types=1);

namespace AgentPress\Audit;

use AgentPress\Database\Db;
use AgentPress\Log\Redactor;
use AgentPress\Security\Crypto;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Auditoria encadeada. Cada linha leva o hash da anterior; a ponta da corrente fica em uma linha
 * de configuração lida com trava (FOR UPDATE), o que põe em fila as escritas simultâneas.
 */
final readonly class AuditLog
{
    private const HEAD = '_audit_head';

    public function __construct(private Db $db, private Crypto $crypto)
    {
    }

    /** @param array<string, mixed> $detail */
    public function write(
        Actor $actor,
        string $action,
        string $outcome = 'ok',
        array $detail = [],
        ?string $targetKind = null,
        ?string $targetId = null,
        ?int $changesetId = null,
        ?int $durationMs = null,
    ): void {
        $this->db->tx(function () use ($actor, $action, $outcome, $detail, $targetKind, $targetId, $changesetId, $durationMs): void {
            $head = $this->head(true);
            $row = [
                'occurred_at' => Clock::now()->format('Y-m-d H:i:s.v'),
                'actor_type' => $actor->type,
                'actor_id' => $actor->id,
                'token_id' => $actor->tokenId,
                'action' => substr($action, 0, 80),
                'target_kind' => $targetKind,
                'target_id' => $targetId,
                'changeset_id' => $changesetId,
                'outcome' => $outcome,
                'duration_ms' => $durationMs,
                'detail' => $detail === [] ? null : Json::canonical(Redactor::data($detail)),
            ];
            $prev = $head['hash'] === '' ? null : (string) hex2bin($head['hash']);
            $hash = $this->hash($row, $prev);
            $id = $this->db->insert('audit_log', $row + ['previous_hash' => $prev, 'row_hash' => $hash]);
            $this->saveHead(['hash' => bin2hex($hash), 'id' => $id, 'count' => $head['count'] + 1, 'anchor' => $head['anchor']]);
        });
    }

    /**
     * Confere a corrente inteira.
     *
     * @return array{ok: bool, rows: int, problem: string|null, at: int|null}
     */
    public function verify(): array
    {
        return $this->db->tx(function (): array {
            $head = $this->head(true);
            $prev = $head['anchor'] === '' ? null : (string) hex2bin($head['anchor']);
            $n = 0;
            $last = 0;
            while (true) {
                $rows = $this->db->rows('SELECT * FROM {audit_log} WHERE id > ? ORDER BY id LIMIT 1000', [$last]);
                if ($rows === []) {
                    break;
                }
                foreach ($rows as $r) {
                    $last = Data::int($r, 'id');
                    ++$n;
                    $stored = Data::str($r, 'row_hash');
                    if (Data::strOrNull($r, 'previous_hash') !== $prev) {
                        return ['ok' => false, 'rows' => $n, 'problem' => 'row_removed', 'at' => $last];
                    }
                    $detail = Data::strOrNull($r, 'detail');
                    $core = array_diff_key($r, ['id' => 1, 'previous_hash' => 1, 'row_hash' => 1]);
                    // O MySQL reescreve o JSON ao guardar; a forma canônica devolve o texto original.
                    $core['detail'] = $detail === null ? null : Json::canonical(json_decode($detail, true));
                    if (!hash_equals($this->hash($core, $prev), $stored)) {
                        return ['ok' => false, 'rows' => $n, 'problem' => 'row_changed', 'at' => $last];
                    }
                    $prev = $stored;
                }
            }
            $ok = bin2hex((string) $prev) === $head['hash'] && $n === $head['count'];

            return ['ok' => $ok, 'rows' => $n, 'problem' => $ok ? null : 'tail_removed', 'at' => $ok ? null : $last];
        });
    }

    /** Apaga o que passou do prazo e guarda a âncora, para a corrente continuar conferível. */
    public function prune(int $months): int
    {
        return $this->db->tx(function () use ($months): int {
            $head = $this->head(true);
            $limit = Clock::now()->modify('-' . max(1, $months) . ' months')->format('Y-m-d H:i:s');
            $edge = $this->db->row('SELECT id, row_hash FROM {audit_log} WHERE occurred_at < ? ORDER BY id DESC LIMIT 1', [$limit]);
            if ($edge === null) {
                return 0;
            }
            $n = $this->db->exec('DELETE FROM {audit_log} WHERE id <= ?', [Data::int($edge, 'id')]);
            $this->saveHead(['hash' => $head['hash'], 'id' => $head['id'], 'count' => $head['count'] - $n, 'anchor' => bin2hex(Data::str($edge, 'row_hash'))]);

            return $n;
        });
    }

    /** @param array<string, mixed> $row */
    private function hash(array $row, ?string $prev): string
    {
        $norm = [];
        foreach ($row as $k => $v) {
            $norm[$k] = $v === null ? null : Data::toStr($v);
        }

        return $this->crypto->mac(bin2hex((string) $prev) . '|' . Json::canonical($norm), 'auditoria');
    }

    /** @return array{hash: string, id: int, count: int, anchor: string} */
    private function head(bool $lock): array
    {
        $v = $this->db->value('SELECT value FROM {settings} WHERE name = ?' . ($lock ? ' FOR UPDATE' : ''), [self::HEAD]);
        if ($v === null) {
            $this->db->exec('INSERT IGNORE INTO {settings} (name, value, is_secret, autoload, updated_at) VALUES (?, ?, 0, 0, ?)', [self::HEAD, '{}', Clock::sql()]);
            $v = $this->db->value('SELECT value FROM {settings} WHERE name = ? FOR UPDATE', [self::HEAD]);
        }
        $h = Json::map($v);

        return ['hash' => Data::str($h, 'hash'), 'id' => Data::int($h, 'id'), 'count' => Data::int($h, 'count'), 'anchor' => Data::str($h, 'anchor')];
    }

    /** @param array{hash: string, id: int, count: int, anchor: string} $head */
    private function saveHead(array $head): void
    {
        $this->db->update('settings', ['value' => Json::encode($head), 'updated_at' => Clock::sql()], ['name' => self::HEAD]);
    }
}
