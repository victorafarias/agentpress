<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/** Busca e listagem de entradas. É a mesma para o agente, para o painel e para as listagens do site. */
final readonly class EntrySearch
{
    public const STATUSES = ['published', 'draft', 'scheduled', 'unpublished'];

    public function __construct(private Db $db, private Types $types, private StagedWrites $staged)
    {
    }

    /**
     * @param array<string, mixed> $q query, type, statuses, visibility, filters, terms, sort {by, direction}, parent, exclude
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function find(array $q, int $limit = 20, int $offset = 0, bool $count = true): array
    {
        $join = '';
        $joinArgs = $where = $args = [];
        $type = Data::str($q, 'type');
        $def = $type === '' ? null : $this->types->get($type);
        if ($type !== '') {
            $where[] = 'e.type_handle = ?';
            $args[] = $type;
        }
        $statuses = array_values(array_intersect(self::STATUSES, Data::strings($q, 'statuses') ?: ['published']));
        $where[] = 'e.status IN (' . implode(',', array_fill(0, max(1, count($statuses)), '?')) . ')';
        array_push($args, ...($statuses ?: ['published']));
        if (Data::str($q, 'visibility') !== '') {
            $where[] = 'e.visibility = ?';
            $args[] = Data::str($q, 'visibility');
        }
        foreach (Data::strings($q, 'not_types') as $h) {
            $where[] = 'e.type_handle <> ?';
            $args[] = $h;
        }
        foreach (Data::strings($q, 'exclude') as $id) {
            $where[] = 'o.public_id <> ?';
            $args[] = $id;
        }
        if (Data::str($q, 'parent') !== '') {
            $where[] = 'e.parent_id = (SELECT id FROM {objects} WHERE public_id = ?)';
            $args[] = Data::str($q, 'parent');
        }
        foreach (Data::map($q, 'filters') as $field => $want) {
            [$sql, $values] = $this->filter($field, $want, $def, $type);
            $where[] = $sql;
            array_push($args, ...$values);
        }
        foreach (Data::map($q, 'terms') as $tax => $slugs) {
            $slugs = array_values(array_filter(is_array($slugs) ? $slugs : [$slugs], is_string(...)));
            foreach ($this->staged->visible(StagedWrites::TERM) as $id => $t) {
                if ($t !== null && $t['taxonomy'] === $tax && in_array($t['slug'], $slugs, true)) {
                    // Na prévia, o termo pode ter outro endereço.
                    $slugs[] = $id;
                }
            }
            if ($slugs !== []) {
                $in = implode(',', array_fill(0, count($slugs), '?'));
                $where[] = "EXISTS (SELECT 1 FROM {entry_terms} et JOIN {terms} t ON t.id = et.term_id WHERE et.object_id = e.object_id AND t.taxonomy_handle = ? AND (t.slug IN ($in) OR t.public_id IN ($in)))";
                array_push($args, $tax, ...$slugs, ...$slugs);
            }
        }
        $order = null;
        $orderArgs = [];
        $text = trim(Data::str($q, 'query'));
        if ($text !== '') {
            [$sql, $values, $score, $scoreArgs] = self::text($text);
            $join .= ' LEFT JOIN {entry_search} s ON s.object_id = e.object_id';
            $where[] = $sql;
            array_push($args, ...$values);
            if ($score !== null) {
                $order = $score . ' DESC, e.published_at DESC';
                $orderArgs = $scoreArgs;
            }
        }
        $sort = Data::map($q, 'sort');
        if ($sort !== [] || $order === null) {
            $sort = $sort === [] ? ($def === null ? ['by' => 'updated_at', 'direction' => 'desc'] : Data::map($def, 'sort')) : $sort;
            $by = Data::str($sort, 'by', 'title');
            $dir = Data::str($sort, 'direction') === 'desc' ? 'DESC' : 'ASC';
            if (in_array($by, ['title', 'published_at', 'updated_at', 'path'], true)) {
                $order = "e.$by $dir";
            } else {
                $col = self::column($this->fieldOf($by, $def, $type));
                $join .= " LEFT JOIN (SELECT object_id, MIN($col) AS v FROM {entry_index} WHERE field = ? GROUP BY object_id) sx ON sx.object_id = e.object_id";
                $joinArgs[] = $by;
                $order = "sx.v IS NULL, sx.v $dir";
            }
            $orderArgs = [];
        }
        $w = implode(' AND ', $where);
        $rows = $this->db->rows(
            "SELECT o.id, o.public_id, o.published_revision_id, e.type_handle, e.title, e.path, e.status, e.visibility, e.published_at, e.updated_at FROM {entries} e JOIN {objects} o ON o.id = e.object_id$join WHERE $w ORDER BY $order, e.object_id DESC LIMIT " . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            [...$joinArgs, ...$args, ...$orderArgs],
        );

        return ['rows' => $rows, 'total' => $count ? $this->db->int("SELECT COUNT(*) FROM {entries} e JOIN {objects} o ON o.id = e.object_id$join WHERE $w", [...$joinArgs, ...$args]) : count($rows)];
    }

    /**
     * Valores filtráveis de cada entrada. Vão junto da listagem para o agente comparar sem abrir uma por uma.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    public function indexed(array $ids): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach ($this->db->rows('SELECT object_id, field, value_string, value_number, value_datetime FROM {entry_index} WHERE object_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id', $ids) as $r) {
            $v = $r['value_number'] !== null ? 0 + (float) Data::toStr($r['value_number']) : ($r['value_datetime'] === null ? $r['value_string'] : Clock::iso($r['value_datetime']));
            $v = is_float($v) && floor($v) === $v ? (int) $v : $v;
            [$id, $field] = [Data::int($r, 'object_id'), Data::str($r, 'field')];
            $have = $out[$id][$field] ?? null;
            // Campo com vários valores vira lista.
            $out[$id][$field] = $have === null ? $v : [...(is_array($have) ? $have : [$have]), $v];
        }

        return $out;
    }

    /**
     * O trecho de cada entrada em que o texto procurado aparece.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    public function snippets(array $ids, string $query): array
    {
        $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', $query) ?: [], static fn (string $w): bool => $w !== '');
        if ($ids === [] || $words === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->rows('SELECT object_id, body FROM {entry_search} WHERE object_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
            $body = Data::str($r, 'body');
            foreach ([trim($query), ...$words] as $w) {
                $at = mb_stripos($body, $w);
                if ($at !== false) {
                    $from = max(0, $at - 60);
                    $out[Data::int($r, 'object_id')] = ($from > 0 ? '…' : '') . trim(mb_substr($body, $from, 160)) . (mb_strlen($body) > $from + 160 ? '…' : '');
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed>|null $def
     *
     * @return array{string, list<mixed>}
     */
    private function filter(string $field, mixed $want, ?array $def, string $type): array
    {
        $f = $this->fieldOf($field, $def, $type);
        $col = self::column($f);
        $cond = [];
        $args = [$field];
        $cast = static fn (mixed $v): mixed => FieldValues::index($v, $f)[0][$col] ?? null;
        $range = is_array($want) && !array_is_list($want) ? Data::toMap($want) : null;
        if ($range !== null) {
            $ops = ['min' => '>=', 'max' => '<=', 'gt' => '>', 'lt' => '<'];
            foreach ($range as $op => $v) {
                if (!isset($ops[$op])) {
                    throw new ToolError('invalid_filter', ['field' => $field], ['problem' => 'use a value, a list of values or { "min": …, "max": … }']);
                }
                $cond[] = "x.$col {$ops[$op]} ?";
                $args[] = $cast($v);
            }
        } else {
            $list = is_array($want) ? array_values($want) : [$want];
            if ($list === []) {
                return ['1 = 1', []];
            }
            $cond[] = "x.$col IN (" . implode(',', array_fill(0, count($list), '?')) . ')';
            array_push($args, ...array_map($cast, $list));
        }

        return ['EXISTS (SELECT 1 FROM {entry_index} x WHERE x.object_id = e.object_id AND x.field = ?' . ($cond === [] ? '' : ' AND ' . implode(' AND ', $cond)) . ')', $args];
    }

    /**
     * @param array<string, mixed>|null $def
     *
     * @return array<string, mixed>
     */
    private function fieldOf(string $field, ?array $def, string $type): array
    {
        if ($def === null) {
            throw new ToolError('filter_needs_type', ['field' => $field]);
        }
        $fields = Types::fields($def);
        if (($fields[$field]['filterable'] ?? false) !== true) {
            throw new ToolError('field_not_filterable', ['field' => $field, 'type' => $type], ['available' => array_keys(array_filter($fields, static fn (array $f): bool => ($f['filterable'] ?? false) === true))]);
        }

        return $fields[$field];
    }

    /** @param array<string, mixed> $f */
    private static function column(array $f): string
    {
        return match ($f['type'] ?? '') {
            'number', 'boolean' => 'value_number',
            'date', 'datetime' => 'value_datetime',
            default => 'value_string',
        };
    }

    /** @return array{string, list<mixed>, string|null, list<mixed>} */
    private static function text(string $text): array
    {
        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_substr($text, 0, 200)) ?: [], static fn (string $w): bool => $w !== ''));
        $long = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 3));
        if ($long === [] || count($long) < count($words)) {
            // Palavras curtas não entram no índice de texto do banco.
            $like = '%' . addcslashes(mb_substr($text, 0, 100), '%_\\') . '%';

            return ['(e.title LIKE ? OR s.body LIKE ?)', [$like, $like], null, []];
        }
        $q = implode(' ', array_map(static fn (string $w): string => '+' . $w . '*', array_slice($long, 0, 12)));
        // Rascunho ainda não tem texto indexado: vale o título.
        $like = '%' . addcslashes(mb_substr($text, 0, 100), '%_\\') . '%';

        return ['(MATCH (s.title, s.body) AGAINST (? IN BOOLEAN MODE) OR e.title LIKE ?)', [$q, $like], 'MATCH (s.title, s.body) AGAINST (? IN BOOLEAN MODE)', [$q]];
    }
}
