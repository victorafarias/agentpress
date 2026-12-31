<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Cria e altera tipos. Se já há conteúdo, mede o impacto antes: campos perdidos e valores que deixariam de valer. */
final readonly class TypeEditor
{
    private const SAMPLE = 1000;

    public function __construct(private Db $db, private ObjectStore $store, private Types $types, private Changesets $changesets, private FieldValues $values)
    {
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array{type: array<string, mixed>, impact: array<string, mixed>}
     */
    public function save(Changeset $c, array $in, bool $accept): array
    {
        return $this->store->with($c->id, function () use ($c, $in, $accept): array {
            $before = $this->types->find(Data::str($in, 'handle'));
            $type = $this->types->normalize($in, $before);
            foreach (Data::maps($type, 'fields') as $f) {
                if ($f['type'] === 'relation' && $this->types->find(Data::str($f, 'to')) === null && $f['to'] !== $type['handle']) {
                    throw new ToolError('type_not_found', ['type' => Data::str($f, 'to')], ['available' => array_keys($this->types->all())]);
                }
            }
            $impact = $before === null ? ['entries' => 0] : $this->impact($before, $type);
            if (($impact['needs_confirmation'] ?? false) === true && !$accept) {
                throw new ToolError('type_impact', ['n' => Data::int($impact, 'entries')], ['impact' => $impact]);
            }
            unset($impact['needs_confirmation']);
            $this->changesets->stage($c, $this->store->ensure('content_type', Data::str($type, 'handle')), $type);

            return ['type' => $type, 'impact' => $impact];
        });
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<string, mixed>
     */
    private function impact(array $before, array $after): array
    {
        $handle = Data::str($after, 'handle');
        $total = $this->db->int("SELECT COUNT(*) FROM {entries} WHERE type_handle = ? AND status = 'published'", [$handle]);
        $was = Types::fields($before);
        $now = Types::fields($after);
        $removed = array_diff(array_keys($was), array_keys($now));
        $lost = array_fill_keys($removed, 0);
        $invalid = [];
        $bad = 0;
        foreach ($this->db->rows("SELECT o.public_id, e.title, r.payload FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.type_handle = ? AND e.status = 'published' LIMIT " . self::SAMPLE, [$handle]) as $row) {
            $values = Data::map(Json::map($row['payload']), 'fields');
            foreach ($removed as $f) {
                $lost[$f] += isset($values[$f]) ? 1 : 0;
            }
            [, $problems] = $this->values->check(array_intersect_key($values, $now), $after);
            if ($problems !== []) {
                ++$bad;
                if (count($invalid) < 5) {
                    $invalid[] = ['entry_id' => $row['public_id'], 'title' => $row['title'], 'problems' => array_slice($problems, 0, 3)];
                }
            }
        }
        $lost = array_filter($lost);

        return array_filter([
            'entries' => $total, 'added_fields' => array_values(array_diff(array_keys($now), array_keys($was))), 'removed_fields' => array_values($removed), 'entries_losing_data' => $lost,
            'entries_with_problems' => $bad, 'examples' => $invalid, 'address_prefix_changed' => $total > 0 && $before['path_prefix'] !== $after['path_prefix'] ? 'existing entries keep their current address' : null,
            'entries_losing_their_page' => Types::hasPage($before) && !Types::hasPage($after) ? $total : null,
            'checked_first' => $total > self::SAMPLE ? self::SAMPLE : null, 'needs_confirmation' => $lost !== [] || $bad > 0,
        ], static fn (mixed $v): bool => $v !== null && $v !== [] && $v !== 0 && $v !== false) + ['entries' => $total];
    }
}
