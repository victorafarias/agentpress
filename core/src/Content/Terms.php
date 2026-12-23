<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Text;

/** Categorias, etiquetas e outras classificações. Valem na hora: não passam por pacote. */
final readonly class Terms
{
    public function __construct(private Db $db, private Types $types, private Settings $settings)
    {
    }

    /** @return array<string, mixed> */
    public function save(string $taxonomy, string $name, string $slug, ?string $id, ?string $parent): array
    {
        if (!isset($this->types->taxonomies()[$taxonomy])) {
            throw new ToolError('taxonomy_not_found', ['taxonomy' => $taxonomy], ['available' => array_keys($this->types->taxonomies())]);
        }
        $locale = $this->settings->str('site.locale');
        $name = Text::clean($name, 160);
        $slug = Text::slug($slug === '' ? $name : $slug, 150);
        if ($name === '' || $slug === '') {
            throw new ToolError('invalid_term');
        }
        $parentId = null;
        if ($parent !== null) {
            $parentId = $this->idOf($taxonomy, $parent);
        }
        $current = $id === null ? null : $this->db->row('SELECT * FROM {terms} WHERE public_id = ?', [$id]);
        if ($id !== null && $current === null) {
            throw new ToolError('term_not_found', ['term' => $id]);
        }
        $same = $this->db->row('SELECT * FROM {terms} WHERE taxonomy_handle = ? AND locale = ? AND slug = ?', [$taxonomy, $locale, $slug]);
        if ($same !== null && $current !== null && $same['id'] !== $current['id']) {
            throw new ToolError('term_exists', ['slug' => $slug]);
        }
        $current ??= $same;
        if ($current === null) {
            $id = Ids::ulid();
            $this->db->insert('terms', ['public_id' => $id, 'taxonomy_handle' => $taxonomy, 'parent_id' => $parentId, 'locale' => $locale, 'slug' => $slug, 'name' => $name]);
        } else {
            $id = Data::str($current, 'public_id');
            for ($p = $parentId; $p !== null; $p = Data::intOrNull($this->db->row('SELECT parent_id FROM {terms} WHERE id = ?', [$p]) ?? [], 'parent_id')) {
                if ($p === Data::int($current, 'id')) {
                    throw new ToolError('term_loop', ['term' => $name]);
                }
            }
            $this->db->update('terms', ['name' => $name, 'slug' => $slug, 'parent_id' => $parentId], ['id' => Data::int($current, 'id')]);
        }

        return ['id' => $id, 'taxonomy' => $taxonomy, 'slug' => $slug, 'name' => $name, 'created' => $current === null];
    }

    public function idOf(string $taxonomy, string $ref): int
    {
        $v = $this->db->value('SELECT id FROM {terms} WHERE taxonomy_handle = ? AND (public_id = ? OR (slug = ? AND locale = ?))', [$taxonomy, $ref, $ref, $this->settings->str('site.locale')]);

        return $v === null ? throw new ToolError('term_not_found', ['term' => $ref]) : Data::toInt($v);
    }

    /** @return list<array<string, mixed>> */
    public function list(string $taxonomy, int $limit = 200): array
    {
        return $this->db->rows("SELECT t.public_id AS id, t.slug, t.name, p.slug AS parent, (SELECT COUNT(*) FROM {entry_terms} x JOIN {entries} e ON e.object_id = x.object_id AND e.status = 'published' WHERE x.term_id = t.id) AS entries FROM {terms} t LEFT JOIN {terms} p ON p.id = t.parent_id WHERE t.taxonomy_handle = ? ORDER BY t.name LIMIT $limit", [$taxonomy]);
    }

    /**
     * Confere os termos de uma entrada (id ou slug) e devolve os ids: o slug pode mudar depois.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed> $type
     *
     * @return array<string, list<string>>
     */
    public function check(array $in, array $type): array
    {
        $known = array_map(static fn (array $t): string => Data::str($t, 'handle'), Data::maps($type, 'taxonomies'));
        $out = [];
        foreach ($in as $tax => $refs) {
            if (!in_array($tax, $known, true)) {
                throw new ToolError('taxonomy_not_found', ['taxonomy' => $tax], ['available' => $known]);
            }
            $ids = [];
            foreach (is_array($refs) ? $refs : [$refs] as $ref) {
                $id = $this->db->value('SELECT public_id FROM {terms} WHERE taxonomy_handle = ? AND (public_id = ? OR slug = ?)', [$tax, Data::toStr($ref), Data::toStr($ref)]);
                if (!is_string($id)) {
                    throw new ToolError('term_not_found', ['term' => Data::toStr($ref)], ['available' => array_column($this->list($tax, 50), 'slug')]);
                }
                $ids[] = $id;
            }
            if ($ids !== []) {
                $out[$tax] = array_values(array_unique($ids));
            }
        }

        return $out;
    }
}
