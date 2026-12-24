<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Text;

/**
 * Grupos de membros. O acesso é conferido na hora de cada pedido, com a data de fim na consulta:
 * ele termina no instante marcado mesmo que nenhuma tarefa rode.
 */
final readonly class Groups
{
    public function __construct(private Db $db, private Settings $settings, private PageCache $cache)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_map(static fn (array $r): array => [
            'slug' => Data::str($r, 'slug'), 'name' => Data::str($r, 'name'), 'default' => Data::int($r, 'is_default') === 1, 'members' => Data::int($r, 'n'),
        ], $this->db->rows('SELECT g.*, (SELECT COUNT(*) FROM {member_group_members} m WHERE m.group_id = g.id AND (m.expires_at IS NULL OR m.expires_at > ?)) AS n FROM {member_groups} g ORDER BY g.name', [Clock::sql()]));
    }

    public function exists(string $slug): bool
    {
        return $this->db->value('SELECT 1 FROM {member_groups} WHERE slug = ?', [$slug]) !== null;
    }

    private function id(string $slug): int
    {
        return $this->db->int('SELECT id FROM {member_groups} WHERE slug = ?', [$slug]) ?: throw new ToolError('group_not_found', ['group' => $slug], ['available' => array_column($this->all(), 'slug')]);
    }

    /**
     * Cria ou muda um grupo. O identificador não muda depois: as páginas restritas apontam para ele.
     *
     * @return array{group: string, name: string, default: bool, created: bool}
     */
    public function save(string $slug, ?string $name, ?bool $default): array
    {
        $slug = $slug !== '' ? $slug : Text::slug((string) $name, 40);
        if (preg_match('/^[a-z][a-z0-9-]{1,39}$/D', $slug) !== 1) {
            throw new ToolError('invalid_handle', ['handle' => $slug]);
        }
        $r = $this->db->row('SELECT * FROM {member_groups} WHERE slug = ?', [$slug]);
        $label = $name === null ? '' : Text::clean($name, 120);
        $label = $label !== '' ? $label : ($r === null ? $slug : Data::str($r, 'name'));
        $isDefault = $default ?? ($r !== null && Data::int($r, 'is_default') === 1);
        if ($r === null) {
            $this->db->insert('member_groups', ['public_id' => Ids::ulid(), 'slug' => $slug, 'name' => $label, 'is_default' => (int) $isDefault]);
        } else {
            $this->db->update('member_groups', ['name' => $label, 'is_default' => (int) $isDefault], ['id' => Data::int($r, 'id')]);
        }

        return ['group' => $slug, 'name' => $label, 'default' => $isDefault, 'created' => $r === null];
    }

    /** Só sai o grupo que não protege nada: sem ele, o conteúdo ficaria trancado para todos sem aviso. */
    public function remove(string $slug): void
    {
        $id = $this->id($slug);
        $used = $this->uses($slug);
        if ($used !== []) {
            throw new ToolError('group_in_use', ['group' => $slug, 'n' => count($used)], ['used_by' => array_slice($used, 0, 20)]);
        }
        $this->db->exec('DELETE FROM {member_groups} WHERE id = ?', [$id]);
        $this->db->afterCommit(fn () => $this->cache->clear());
    }

    /** @return list<array<string, string>> páginas (no ar ou em preparo) e arquivos restritos a este grupo */
    public function uses(string $slug): array
    {
        $out = [];
        $like = '%"' . $slug . '"%';
        foreach ($this->db->rows(
            "SELECT DISTINCT o.public_id, e.title, r.payload FROM {revisions} r JOIN {objects} o ON o.id = r.object_id JOIN {entries} e ON e.object_id = o.id JOIN {changesets} c ON c.id = r.changeset_id WHERE (r.id = o.published_revision_id OR c.status = 'open') AND r.payload LIKE ?",
            [$like],
        ) as $r) {
            if (in_array($slug, Data::strings(\AgentPress\Support\Json::map($r['payload']), 'groups'), true)) {
                $out[Data::str($r, 'public_id')] = ['entry_id' => Data::str($r, 'public_id'), 'title' => Data::str($r, 'title')];
            }
        }
        foreach ($this->db->rows('SELECT public_id, file_name FROM {media} WHERE member_groups LIKE ? AND trashed_at IS NULL', [$like]) as $r) {
            $out[Data::str($r, 'public_id')] = ['media_id' => Data::str($r, 'public_id'), 'title' => Data::str($r, 'file_name')];
        }

        return array_values($out);
    }

    /** @return list<array{slug: string, name: string, until: string|null, active: bool}> */
    public function of(int $memberId): array
    {
        $now = Clock::sql();

        return array_map(static fn (array $r): array => [
            'slug' => Data::str($r, 'slug'), 'name' => Data::str($r, 'name'), 'until' => Data::strOrNull($r, 'expires_at'), 'active' => Data::strOrNull($r, 'expires_at') === null || Data::str($r, 'expires_at') > $now,
        ], $this->db->rows('SELECT g.slug, g.name, m.expires_at FROM {member_group_members} m JOIN {member_groups} g ON g.id = m.group_id WHERE m.member_id = ? ORDER BY g.name', [$memberId]));
    }

    /**
     * @param string|null $until data de fim em UTC (exclusiva), ou null para sempre
     */
    public function add(int $memberId, string $slug, ?string $until): void
    {
        $this->db->exec('INSERT INTO {member_group_members} (group_id, member_id, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE expires_at = VALUES(expires_at)', [$this->id($slug), $memberId, $until]);
    }

    public function drop(int $memberId, string $slug): void
    {
        $this->db->exec('DELETE FROM {member_group_members} WHERE group_id = ? AND member_id = ?', [$this->id($slug), $memberId]);
    }

    public function addDefaults(int $memberId): void
    {
        $this->db->exec('INSERT IGNORE INTO {member_group_members} (group_id, member_id, expires_at) SELECT id, ?, NULL FROM {member_groups} WHERE is_default = 1', [$memberId]);
    }

    /** Data de fim como a pessoa a escreve: um dia sozinho vale até o fim dele, no fuso do site. */
    public function until(string $s): ?string
    {
        if ($s === '') {
            return null;
        }
        $tz = new \DateTimeZone($this->settings->str('site.timezone'));
        foreach (['!Y-m-d', '!Y-m-d\TH:i'] as $f) {
            $d = \DateTimeImmutable::createFromFormat($f, $s, $tz);
            if ($d !== false && $d->format(ltrim($f, '!')) === $s) {
                return ($f === '!Y-m-d' ? $d->modify('+1 day -1 second') : $d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        throw new ToolError('invalid_date', ['value' => $s]);
    }
}
