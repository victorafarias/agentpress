<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Text;

/**
 * Categorias, etiquetas e outras classificações. Valem na hora ou, com um pacote, quando ele é publicado.
 *
 * @phpstan-type Term array{id: string, taxonomy: string, locale: string, slug: string, name: string, parent: string|null}
 */
final readonly class Terms
{
    private const SELECT = 'SELECT t.id AS row_id, t.public_id AS id, t.taxonomy_handle AS taxonomy, t.locale, t.slug, t.name, p.public_id AS parent FROM {terms} t LEFT JOIN {terms} p ON p.id = t.parent_id';

    public function __construct(private Db $db, private Types $types, private Settings $settings, private ObjectStore $store, private StagedWrites $staged)
    {
    }

    /** @return array<string, mixed> */
    public function save(string $taxonomy, string $name, string $slug, ?string $id, ?string $parent, ?Changeset $c = null): array
    {
        if ($c !== null && $this->store->overlayId() !== $c->id) {
            return $this->store->with($c->id, fn (): array => $this->save($taxonomy, $name, $slug, $id, $parent, $c));
        }
        if (!isset($this->types->taxonomies()[$taxonomy])) {
            throw new ToolError('taxonomy_not_found', ['taxonomy' => $taxonomy], ['available' => array_keys($this->types->taxonomies())]);
        }
        $locale = $this->settings->str('site.locale');
        $name = Text::clean($name, 160);
        $slug = Text::slug($slug === '' ? $name : $slug, 150);
        if ($name === '' || $slug === '') {
            throw new ToolError('invalid_term');
        }
        $above = $parent === null ? null : $this->ref($taxonomy, $parent, $locale) ?? throw new ToolError('term_not_found', ['term' => $parent]);
        $current = $id === null ? null : $this->find($id);
        if ($id !== null && $current === null) {
            throw new ToolError('term_not_found', ['term' => $id]);
        }
        $same = $this->at($taxonomy, $slug, $locale);
        if ($same !== null && $current !== null && $same['id'] !== $current['id']) {
            throw new ToolError('term_exists', ['slug' => $slug]);
        }
        $current ??= $same;
        $id = $current === null ? Ids::ulid() : $current['id'];
        for ($p = $above; $p !== null; $p = $p['parent'] === null ? null : $this->find($p['parent'])) {
            if ($p['id'] === $id) {
                throw new ToolError('term_loop', ['term' => $name]);
            }
        }
        $value = ['taxonomy' => $current['taxonomy'] ?? $taxonomy, 'locale' => $current['locale'] ?? $locale, 'slug' => $slug, 'name' => $name, 'parent' => $above === null ? null : $above['id']];
        if ($c === null) {
            $this->apply($id, $value);
        } else {
            $this->staged->put($c, StagedWrites::TERM, $id, $this->live($id), $value);
        }

        return ['id' => $id, 'taxonomy' => $taxonomy, 'slug' => $slug, 'name' => $name, 'created' => $current === null];
    }

    /**
     * Grava um termo inteiro. Nulo apaga, e só se nenhum conteúdo o usa: sem o termo, a classificação dele se perderia em silêncio.
     *
     * @param array<string, mixed>|null $value como em live()
     */
    public function apply(string $id, ?array $value): void
    {
        if ($value === null) {
            if ($this->db->value('SELECT 1 FROM {entry_terms} x JOIN {terms} t ON t.id = x.term_id WHERE t.public_id = ? LIMIT 1', [$id]) !== null) {
                throw new ToolError('term_in_use', ['term' => Data::str($this->live($id) ?? [], 'name')]);
            }
            $this->db->exec('DELETE FROM {terms} WHERE public_id = ?', [$id]);

            return;
        }
        $parent = Data::strOrNull($value, 'parent');
        $row = ['parent_id' => $parent === null ? null : $this->db->value('SELECT id FROM {terms} WHERE public_id = ?', [$parent]), 'slug' => Data::str($value, 'slug'), 'name' => Data::str($value, 'name')];
        if ($this->db->value('SELECT 1 FROM {terms} WHERE taxonomy_handle = ? AND locale = ? AND slug = ? AND public_id <> ?', [Data::str($value, 'taxonomy'), Data::str($value, 'locale'), $row['slug'], $id]) !== null) {
            throw new ToolError('term_exists', ['slug' => $row['slug']]);
        }
        if ($this->live($id) === null) {
            $this->db->insert('terms', ['public_id' => $id, 'taxonomy_handle' => Data::str($value, 'taxonomy'), 'locale' => Data::str($value, 'locale')] + $row);
        } else {
            $this->db->update('terms', $row, ['public_id' => $id]);
        }
    }

    /**
     * O termo no ar, na forma que um pacote guarda.
     *
     * @return array<string, mixed>|null
     */
    public function live(string $id): ?array
    {
        $r = $this->db->row(self::SELECT . ' WHERE t.public_id = ?', [$id]);

        return $r === null ? null : array_diff_key(self::term($r), ['id' => 1]);
    }

    /** @return Term|null o termo como se vê agora: o do pacote em prévia, se ele o muda, ou o do site */
    public function find(string $id): ?array
    {
        $staged = $this->staged->visible(StagedWrites::TERM);
        $v = array_key_exists($id, $staged) ? $staged[$id] : $this->live($id);

        return $v === null ? null : self::term(['id' => $id] + $v);
    }

    /**
     * @param string|null $locale nulo: em qualquer língua
     *
     * @return Term|null
     */
    public function at(string $taxonomy, string $slug, ?string $locale = null): ?array
    {
        $staged = $this->staged->visible(StagedWrites::TERM);
        foreach ($staged as $id => $v) {
            if ($v !== null && $v['taxonomy'] === $taxonomy && $v['slug'] === $slug && ($locale === null || $v['locale'] === $locale)) {
                return self::term(['id' => $id] + $v);
            }
        }
        foreach ($this->db->rows(self::SELECT . ' WHERE t.taxonomy_handle = ? AND t.slug = ?' . ($locale === null ? '' : ' AND t.locale = ?'), $locale === null ? [$taxonomy, $slug] : [$taxonomy, $slug, $locale]) as $r) {
            // O pacote em prévia deu outro nome a este.
            if (!array_key_exists(Data::str($r, 'id'), $staged)) {
                return self::term($r);
            }
        }

        return null;
    }

    /** @return Term|null */
    private function ref(string $taxonomy, string $ref, ?string $locale = null): ?array
    {
        $t = Ids::isUlid($ref) ? $this->find($ref) : null;

        return $t !== null && $t['taxonomy'] === $taxonomy ? $t : $this->at($taxonomy, $ref, $locale);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return Term
     */
    private static function term(array $r): array
    {
        return ['id' => Data::str($r, 'id'), 'taxonomy' => Data::str($r, 'taxonomy'), 'locale' => Data::str($r, 'locale'), 'slug' => Data::str($r, 'slug'), 'name' => Data::str($r, 'name'), 'parent' => Data::strOrNull($r, 'parent')];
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
                $ids[] = ($this->ref($tax, Data::toStr($ref)) ?? throw new ToolError('term_not_found', ['term' => Data::toStr($ref)], ['available' => array_column($this->list($tax, 50), 'slug')]))['id'];
            }
            if ($ids !== []) {
                $out[$tax] = array_values(array_unique($ids));
            }
        }

        return $out;
    }
}
