<?php

declare(strict_types=1);

namespace AgentPress\Audit;

use AgentPress\Content\Actors;
use AgentPress\Content\FieldValues;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/** Leitura da auditoria, para o painel e para audit_query. */
final readonly class AuditReader
{
    public function __construct(private Db $db, private Actors $actors, private Settings $settings)
    {
    }

    /**
     * @param array<string, mixed> $q
     *
     * @return array<string, mixed>
     */
    public function query(array $q, int $limit): array
    {
        $where = ['1 = 1'];
        $args = [];
        $action = Data::str($q, 'action');
        if ($action !== '') {
            $where[] = 'a.action LIKE ?';
            $args[] = addcslashes($action, '%_\\') . (str_ends_with($action, '.') ? '%' : '');
        }
        foreach (['outcome' => 'outcome', 'actor' => 'actor_type'] as $k => $col) {
            if (Data::str($q, $k) !== '') {
                $where[] = "a.$col = ?";
                $args[] = Data::str($q, $k);
            }
        }
        if (Data::str($q, 'since') !== '') {
            $where[] = 'a.occurred_at >= ?';
            $args[] = FieldValues::utc(Data::str($q, 'since'), $this->settings->str('site.timezone')) ?? throw new ToolError('invalid_date', ['value' => Data::str($q, 'since')]);
        }
        if (Data::int($q, 'before_id') > 0) {
            $where[] = 'a.id < ?';
            $args[] = Data::int($q, 'before_id');
        }
        $rows = $this->db->rows('SELECT a.*, c.public_id AS changeset FROM {audit_log} a LEFT JOIN {changesets} c ON c.id = a.changeset_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT ' . ($limit + 1), $args);
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $out = [];
        foreach ($rows as $r) {
            $detail = Json::map($r['detail'] ?? null);
            $out[] = array_filter([
                'when' => Clock::iso(substr(Data::str($r, 'occurred_at'), 0, 19)), 'who' => $this->actors->name(Data::str($r, 'actor_type'), Data::intOrNull($r, 'actor_id')), 'actor' => $r['actor_type'], 'action' => $r['action'],
                'outcome' => $r['outcome'], 'target' => $r['target_id'] === null ? null : Data::str($r, 'target_kind') . ':' . Data::str($r, 'target_id'), 'changeset_id' => $r['changeset'],
                'duration_ms' => $r['duration_ms'], 'detail' => $detail === [] ? null : Text::excerpt(Json::encode($detail), 300),
            ], static fn (mixed $v): bool => $v !== null);
        }

        return ['events' => $out] + ($more ? ['next_before_id' => Data::int($rows[count($rows) - 1], 'id')] : []);
    }
}
