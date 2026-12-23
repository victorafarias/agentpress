<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;

/**
 * Objetos com versão e a leitura do que está no ar. Com overlay(), a leitura passa a mostrar também
 * o que está preparado em um pacote aberto: é assim que a prévia funciona.
 */
final class ObjectStore
{
    private ?int $overlay = null;

    /** @var array<string, array<string, array<string, mixed>>> por tipo: nome => conteúdo */
    private array $cache = [];

    public function __construct(private readonly Db $db)
    {
    }

    public function overlay(?int $changesetId): void
    {
        $this->overlay = $changesetId;
        $this->cache = [];
    }

    public function overlayId(): ?int
    {
        return $this->overlay;
    }

    /**
     * Executa a função enxergando o pacote aplicado e volta ao estado anterior.
     *
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public function with(?int $changesetId, \Closure $fn): mixed
    {
        $before = $this->overlay;
        $this->overlay($changesetId);
        try {
            return $fn();
        } finally {
            $this->overlay($before);
        }
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    public function find(string $publicId): ?StoredObject
    {
        $r = $this->db->row('SELECT * FROM {objects} WHERE public_id = ?', [$publicId]);

        return $r === null ? null : StoredObject::from($r);
    }

    public function byId(int $id): ?StoredObject
    {
        $r = $this->db->row('SELECT * FROM {objects} WHERE id = ?', [$id]);

        return $r === null ? null : StoredObject::from($r);
    }

    public function byHandle(string $kind, string $handle): ?StoredObject
    {
        $r = $this->db->row('SELECT * FROM {objects} WHERE kind = ? AND handle = ?', [$kind, $handle]);

        return $r === null ? null : StoredObject::from($r);
    }

    /** Cria o objeto se ainda não existir. Entradas não têm nome fixo. */
    public function ensure(string $kind, ?string $handle): StoredObject
    {
        $found = $handle === null ? null : $this->byHandle($kind, $handle);
        if ($found !== null) {
            return $found;
        }
        $pid = Ids::ulid();
        if ($handle === null) {
            $id = $this->db->insert('objects', ['public_id' => $pid, 'kind' => $kind, 'handle' => null, 'created_at' => Clock::sql()]);

            return new StoredObject($id, $pid, $kind, null, null, false);
        }
        $this->db->exec('INSERT IGNORE INTO {objects} (public_id, kind, handle, created_at) VALUES (?, ?, ?, ?)', [$pid, $kind, $handle, Clock::sql()]);

        return $this->byHandle($kind, $handle) ?? throw new \LogicException('Objeto não criado.');
    }

    /** Última versão aplicada ao site, inclusive quando ela tirou o objeto do ar. */
    public function current(StoredObject $o): ?int
    {
        if ($o->publishedRevision !== null) {
            return $o->publishedRevision;
        }
        $v = $this->db->value('SELECT r.id FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND c.published_at IS NOT NULL ORDER BY c.published_at DESC, r.id DESC LIMIT 1', [$o->id]);

        return $v === null ? null : Data::toInt($v);
    }

    public function revision(int $id): ?Revision
    {
        $r = $this->db->row('SELECT * FROM {revisions} WHERE id = ?', [$id]);

        return $r === null ? null : Revision::from($r);
    }

    /**
     * Conteúdo de várias versões em uma consulta só, para listagens.
     *
     * @param list<int> $revisionIds
     *
     * @return list<array<string, mixed>>
     */
    public function payloads(array $revisionIds): array
    {
        return $revisionIds === [] ? [] : $this->db->rows('SELECT object_id, payload FROM {revisions} WHERE id IN (' . implode(',', array_map(intval(...), $revisionIds)) . ')');
    }

    public function staged(int $changesetId, int $objectId): ?Revision
    {
        $r = $this->db->row('SELECT * FROM {revisions} WHERE changeset_id = ? AND object_id = ?', [$changesetId, $objectId]);

        return $r === null ? null : Revision::from($r);
    }

    /** @return list<Revision> */
    public function stagedIn(int $changesetId): array
    {
        return array_map(Revision::from(...), $this->db->rows('SELECT * FROM {revisions} WHERE changeset_id = ? ORDER BY id', [$changesetId]));
    }

    /** Versão visível agora: a do pacote em prévia, se houver, ou a publicada. */
    public function visible(StoredObject $o): ?Revision
    {
        if ($this->overlay !== null) {
            $r = $this->staged($this->overlay, $o->id);
            if ($r !== null) {
                return $r;
            }
        }

        return $o->publishedRevision === null ? null : $this->revision($o->publishedRevision);
    }

    /**
     * Todos os objetos visíveis de um tipo com nome fixo (temas, componentes, menus…).
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(string $kind): array
    {
        if (isset($this->cache[$kind])) {
            return $this->cache[$kind];
        }
        $out = [];
        foreach ($this->db->rows('SELECT o.handle, r.payload FROM {objects} o JOIN {revisions} r ON r.id = o.published_revision_id WHERE o.kind = ? AND o.handle IS NOT NULL ORDER BY o.handle', [$kind]) as $r) {
            $out[Data::str($r, 'handle')] = Json::map($r['payload']);
        }
        if ($this->overlay !== null) {
            foreach ($this->db->rows('SELECT o.handle, r.payload, r.operation FROM {revisions} r JOIN {objects} o ON o.id = r.object_id WHERE r.changeset_id = ? AND o.kind = ? AND o.handle IS NOT NULL', [$this->overlay, $kind]) as $r) {
                if ($r['operation'] === 'upsert') {
                    $out[Data::str($r, 'handle')] = Json::map($r['payload']);
                } else {
                    unset($out[Data::str($r, 'handle')]);
                }
            }
        }

        return $this->cache[$kind] = $out;
    }

    /** @return array<string, mixed>|null */
    public function get(string $kind, string $handle): ?array
    {
        return $this->all($kind)[$handle] ?? null;
    }
}
