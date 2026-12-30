<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Queue\Queue;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Refaz as tabelas de leitura (ap_entries e as ligadas a ela) a partir das revisões.
 * O resultado depende só das revisões: rebuild() chega ao mesmo estado que as publicações.
 */
final readonly class Projector
{
    /** Acima disso, refazer o índice de um tipo vai para a fila. */
    private const INLINE = 300;

    public function __construct(private Db $db, private ObjectStore $store, private Types $types, private Redirects $redirects, private Queue $queue, private Blocks $blocks)
    {
    }

    /**
     * Aplica um pacote publicado. Roda dentro da transação de publicação.
     *
     * @param list<Revision> $revisions
     * @param string $when o instante gravado no pacote; ler o relógio de novo daria outro segundo, e rebuild() não chegaria ao mesmo estado
     *
     * @return list<string> etiquetas de cache afetadas
     */
    public function apply(array $revisions, string $when): array
    {
        $tags = $entries = $types = $old = [];
        foreach ($revisions as $r) {
            $o = $this->store->byId($r->objectId);
            if ($o === null) {
                continue;
            }
            if ($o->kind === 'entry') {
                $old[$o->id] = $this->db->row('SELECT path, status, type_handle FROM {entries} WHERE object_id = ?', [$o->id]);
            }
            $this->db->update('objects', [
                'published_revision_id' => $r->operation === 'upsert' ? $r->id : null,
                'trashed_at' => $r->operation === 'trash' ? $when : null,
            ], ['id' => $o->id]);
            if ($o->kind === 'entry') {
                $entries[] = [$o, $r];
            } else {
                $tags[] = $o->kind === 'theme' ? 'theme' : $o->kind . ':' . $o->handle;
                if ($o->kind === 'content_type') {
                    $types[] = (string) $o->handle;
                }
            }
        }
        $this->store->forget();
        // Primeiro sai tudo, depois entra: duas páginas podem trocar de endereço no mesmo pacote.
        foreach ($entries as [$o]) {
            $this->db->exec('DELETE FROM {entries} WHERE object_id = ?', [$o->id]);
        }
        foreach ($entries as [$o, $r]) {
            $before = $old[$o->id] ?? null;
            $type = Data::str($r->payload, 'type');
            array_push($tags, 'entry:' . $o->publicId, 'list:' . $type);
            if ($r->operation !== 'trash') {
                $this->project($o, $r, $when);
            }
            $path = Data::str($r->payload, 'path');
            if ($r->operation === 'upsert') {
                $this->redirects->release(Data::str($r->payload, 'locale'), $path);
                $tags[] = 'path:' . $path;
                if ($before !== null && in_array($before['status'], ['published', 'unpublished'], true) && $before['path'] !== $path) {
                    $this->redirects->moved(Data::str($before, 'path'), $path);
                    $tags[] = 'path:' . Data::str($before, 'path');
                }
            }
        }
        foreach ($types as $handle) {
            $tags[] = 'list:' . $handle;
            if ($this->db->int('SELECT COUNT(*) FROM {entries} WHERE type_handle = ?', [$handle]) > self::INLINE) {
                $this->queue->push(ReindexJob::type(), ['type' => $handle]);
            } else {
                $this->reindex($handle);
            }
        }

        return array_values(array_unique($tags));
    }

    /** Reserva o endereço de um rascunho e o mostra nas listagens de rascunho. */
    public function draft(StoredObject $o, Revision $r, bool $scheduled = false): void
    {
        $status = $this->db->value('SELECT status FROM {entries} WHERE object_id = ?', [$o->id]);
        if ($status !== null && !in_array($status, ['draft', 'scheduled'], true)) {
            return;
        }
        $this->db->exec('DELETE FROM {entries} WHERE object_id = ?', [$o->id]);
        $this->insert($o, $r, $scheduled ? 'scheduled' : 'draft', null, $r->updatedAt);
    }

    /** Libera o endereço de um rascunho que nunca foi publicado. */
    public function releaseDraft(StoredObject $o): void
    {
        if ($o->kind === 'entry') {
            $this->db->exec("DELETE FROM {entries} WHERE object_id = ? AND status IN ('draft','scheduled')", [$o->id]);
        }
    }

    public function markScheduled(int $changesetId, bool $on): void
    {
        $this->db->exec(
            "UPDATE {entries} e JOIN {revisions} r ON r.object_id = e.object_id AND r.changeset_id = ? SET e.status = ? WHERE e.status IN ('draft','scheduled')",
            [$changesetId, $on ? 'scheduled' : 'draft'],
        );
    }

    private function project(StoredObject $o, Revision $r, string $when): void
    {
        $at = Data::str($r->payload, 'published_at');
        $first = $at !== '' ? FieldValues::utc($at, 'UTC') : null;
        if ($first === null && $r->operation === 'upsert') {
            $first = Data::toStr($this->db->value("SELECT MIN(c.published_at) FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND r.operation = 'upsert'", [$o->id]), $when);
        }
        $this->insert($o, $r, $r->operation === 'upsert' ? 'published' : 'unpublished', $first, $when);
        $type = $this->types->find(Data::str($r->payload, 'type'));
        if ($type !== null) {
            $this->index($o->id, $r->payload, $type);
        }
        $this->terms($o->id, $r->payload);
        $this->db->insert('entry_search', ['object_id' => $o->id, 'title' => Data::str($r->payload, 'title'), 'body' => $this->body($r->payload, $type ?? [])]);
        foreach (Data::strings($r->payload, 'groups') as $g) {
            $this->db->exec('INSERT IGNORE INTO {entry_groups} (object_id, group_id) SELECT ?, id FROM {member_groups} WHERE slug = ?', [$o->id, $g]);
        }
    }

    /**
     * O texto em que a busca procura.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $type
     */
    private function body(array $payload, array $type): string
    {
        return mb_strcut(trim($this->blocks->text(Data::maps($payload, 'blocks')) . "\n" . self::fieldText($payload, $type)), 0, 1_000_000);
    }

    private function insert(StoredObject $o, Revision $r, string $status, ?string $publishedAt, string $updatedAt): void
    {
        $p = $r->payload;
        $path = Data::str($p, 'path');
        try {
            $this->db->insert('entries', [
                'object_id' => $o->id, 'type_handle' => Data::str($p, 'type'), 'locale' => Data::str($p, 'locale'), 'parent_id' => $this->idOf(Data::str($p, 'parent')),
                'author_id' => $this->db->value('SELECT id FROM {users} WHERE public_id = ?', [Data::str($p, 'author')]), 'title' => mb_substr(Data::str($p, 'title'), 0, 255),
                'path' => $path, 'path_hash' => self::pathHash($path), 'status' => $status, 'visibility' => Data::str($p, 'visibility') === 'members' ? 'members' : 'public',
                'published_at' => $publishedAt, 'updated_at' => $updatedAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ToolError('path_taken', ['path' => $path]);
        }
    }

    private function idOf(string $publicId): ?int
    {
        return $publicId === '' ? null : $this->store->find($publicId)?->id;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $type
     */
    private function index(int $objectId, array $payload, array $type): void
    {
        $values = Data::map($payload, 'fields');
        $rows = [];
        foreach (Types::fields($type) as $name => $d) {
            if (($d['filterable'] ?? false) === true && isset($values[$name])) {
                foreach (FieldValues::index($values[$name], $d) as $row) {
                    array_push($rows, $objectId, $name, $row['value_string'], $row['value_number'], $row['value_datetime']);
                }
            }
        }
        if ($rows !== []) {
            $this->db->exec('INSERT INTO {entry_index} (object_id, field, value_string, value_number, value_datetime) VALUES ' . implode(', ', array_fill(0, intdiv(count($rows), 5), '(?, ?, ?, ?, ?)')), $rows);
        }
    }

    /** @param array<string, mixed> $payload */
    private function terms(int $objectId, array $payload): void
    {
        foreach (Data::map($payload, 'terms') as $ids) {
            foreach (is_array($ids) ? $ids : [] as $id) {
                $this->db->exec('INSERT IGNORE INTO {entry_terms} (term_id, object_id) SELECT id, ? FROM {terms} WHERE public_id = ?', [$objectId, Data::toStr($id)]);
            }
        }
    }

    /** Refaz o índice de campos e o texto de busca das entradas de um tipo, quando a definição dele muda. */
    public function reindex(string $handle, ?\Closure $progress = null): int
    {
        $type = $this->types->find($handle);
        if ($type === null) {
            return 0;
        }
        $n = 0;
        $last = 0;
        do {
            $rows = $this->db->rows('SELECT o.id, r.payload FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.type_handle = ? AND o.id > ? ORDER BY o.id LIMIT 200', [$handle, $last]);
            $this->db->tx(function () use ($rows, $type): void {
                foreach ($rows as $r) {
                    $this->db->exec('DELETE FROM {entry_index} WHERE object_id = ?', [Data::int($r, 'id')]);
                    $payload = Json::map($r['payload']);
                    $this->index(Data::int($r, 'id'), $payload, $type);
                    $this->db->update('entry_search', ['body' => $this->body($payload, $type)], ['object_id' => Data::int($r, 'id')]);
                }
            });
            $n += count($rows);
            $last = $rows === [] ? 0 : Data::int($rows[count($rows) - 1], 'id');
            $progress?->__invoke($n);
        } while (count($rows) === 200);

        return $n;
    }

    /** Apaga as projeções e refaz tudo a partir das revisões. */
    public function rebuild(): int
    {
        return $this->db->tx(function (): int {
            $this->db->exec('DELETE FROM {entries}');
            $n = 0;
            $last = 0;
            while (($rows = $this->db->rows("SELECT id FROM {objects} WHERE kind = 'entry' AND trashed_at IS NULL AND id > ? ORDER BY id LIMIT 500", [$last])) !== []) {
                foreach ($rows as $row) {
                    $last = Data::int($row, 'id');
                    $o = $this->store->byId($last);
                    if ($o === null) {
                        continue;
                    }
                    $current = $this->store->current($o);
                    $r = $current === null ? null : $this->store->revision($current);
                    if ($r !== null) {
                        $this->project($o, $r, Data::toStr($this->db->value('SELECT published_at FROM {changesets} WHERE id = ?', [$r->changesetId])));
                    } else {
                        $d = $this->db->row("SELECT r.*, c.publish_at FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND c.status = 'open' ORDER BY r.id LIMIT 1", [$o->id]);
                        if ($d === null) {
                            continue;
                        }
                        $this->draft($o, Revision::from($d), $d['publish_at'] !== null);
                    }
                    ++$n;
                }
            }

            return $n;
        });
    }

    public static function pathHash(string $path): string
    {
        return hash('sha256', $path, true);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $type
     */
    private static function fieldText(array $payload, array $type): string
    {
        $out = [];
        // Quem visita não acha uma página por um texto que ela não mostra.
        $values = Types::shown(Data::map($payload, 'fields'), $type);
        foreach (Types::fields($type) as $name => $d) {
            if (in_array($d['type'] ?? '', ['text', 'long_text', 'rich_text', 'select'], true) && isset($values[$name])) {
                foreach (is_array($values[$name]) ? $values[$name] : [$values[$name]] as $v) {
                    $out[] = html_entity_decode(strip_tags(Data::toStr($v)));
                }
            }
        }

        return implode("\n", $out);
    }
}
