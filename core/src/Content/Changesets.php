<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Site\PageCache;
use AgentPress\Site\PurgeJob;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/**
 * Pacotes de mudança. Publicar move os ponteiros de todos os objetos em uma transação: entra tudo ou nada.
 * Desfazer é publicar outro pacote com as versões anteriores.
 */
final readonly class Changesets
{
    public function __construct(
        private Db $db,
        private ObjectStore $store,
        private Projector $projector,
        private Queue $queue,
        private PageCache $cache,
        private Actors $actors,
        private ChangesetExtensions $extensions,
        private Translator $t,
        private Settings $settings,
    ) {
    }

    public function open(string $title, string $reason, Actor $actor, ?int $revertsId = null): Changeset
    {
        $now = Clock::sql();
        $pid = Ids::ulid();
        $title = Text::clean($title, 190);
        $id = $this->db->insert('changesets', [
            'public_id' => $pid, 'title' => $title === '' ? $this->t->t('changeset.untitled', [], $this->settings->str('site.locale')) : $title, 'reason' => Text::clean($reason, 2000), 'status' => 'open', 'reverts_id' => $revertsId,
            'actor_type' => $actor->type === 'anonymous' ? 'system' : $actor->type, 'actor_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $this->byId($id);
    }

    public function byId(int $id): Changeset
    {
        $r = $this->db->row('SELECT * FROM {changesets} WHERE id = ?', [$id]);

        return $r === null ? throw new \LogicException('Pacote inexistente.') : Changeset::from($r);
    }

    public function find(string $publicId): Changeset
    {
        $r = $this->db->row('SELECT * FROM {changesets} WHERE public_id = ?', [$publicId]);

        return $r === null ? throw new ToolError('changeset_not_found') : Changeset::from($r);
    }

    /** Pacote que ainda aceita mudanças, já travado para esta transação. */
    public function editable(string $publicId): Changeset
    {
        $r = $this->db->row('SELECT * FROM {changesets} WHERE public_id = ? FOR UPDATE', [$publicId]);
        if ($r === null) {
            throw new ToolError('changeset_not_found');
        }
        $c = Changeset::from($r);
        if ($c->status !== 'open') {
            throw new ToolError('changeset_closed', ['status' => $c->status]);
        }

        return $c;
    }

    /**
     * A versão que o autor diz ter lido, conferida antes de mexer: se o site mudou depois dela, o trecho ou o caminho que ele cita pode ser outro.
     */
    public function read(Changeset $c, StoredObject $o, string $revision): int
    {
        $v = $this->db->value('SELECT id FROM {revisions} WHERE public_id = ? AND object_id = ?', [$revision, $o->id]);
        $read = $v === null ? throw new ToolError('revision_not_found', ['revision' => $revision, 'read' => self::reader($o->kind)]) : Data::toInt($v);
        $this->refuseStale($o, $read, $this->store->staged($c->id, $o->id), $this->store->current($o));

        return $read;
    }

    private function refuseStale(StoredObject $o, int $read, ?Revision $staged, ?int $current): void
    {
        // O pacote que partiu de uma versão antiga já não entra: melhor saber agora do que ao publicar.
        if (($read !== ($staged->id ?? $current) && $read !== $current) || ($staged !== null && $staged->base !== $current)) {
            throw $this->conflictError([$this->conflict($o, ($current === null ? null : $this->store->revision($current))->payload ?? [], $current)]);
        }
    }

    /**
     * Prepara uma versão. Editar de novo o mesmo objeto no mesmo pacote substitui a anterior.
     *
     * @param array<string, mixed> $payload
     * @param int|null $expected versão que o autor tinha lido, para avisar cedo sobre conflito
     */
    public function stage(Changeset $c, StoredObject $o, array $payload, string $operation = 'upsert', ?int $expected = null): Revision
    {
        return $this->db->tx(function () use ($c, $o, $payload, $operation, $expected): Revision {
            $this->db->value('SELECT id FROM {objects} WHERE id = ? FOR UPDATE', [$o->id]);
            $o = $this->store->byId($o->id) ?? $o;
            $current = $this->store->current($o);
            $now = Clock::sql();
            $existing = $this->store->staged($c->id, $o->id);
            if ($expected !== null) {
                $this->refuseStale($o, $expected, $existing, $current);
            }
            $values = ['operation' => $operation, 'payload' => Json::encode((object) $payload), 'payload_hash' => Json::hash($payload), 'updated_at' => $now];
            if ($existing !== null) {
                $this->db->update('revisions', $values, ['id' => $existing->id]);
                $id = $existing->id;
            } else {
                $id = $this->db->insert('revisions', $values + [
                    'public_id' => Ids::ulid(), 'object_id' => $o->id, 'changeset_id' => $c->id, 'base_revision_id' => $current,
                    'number' => $this->db->int('SELECT COALESCE(MAX(number), 0) + 1 FROM {revisions} WHERE object_id = ?', [$o->id]), 'created_at' => $now,
                ]);
            }
            $this->db->update('changesets', ['updated_at' => $now], ['id' => $c->id]);
            $this->store->forget();

            return $this->store->revision($id) ?? throw new \LogicException('Versão não gravada.');
        });
    }

    /** Remove do pacote uma mudança ainda não publicada. */
    public function unstage(Changeset $c, StoredObject $o): void
    {
        $this->db->exec('DELETE FROM {revisions} WHERE changeset_id = ? AND object_id = ?', [$c->id, $o->id]);
        $this->projector->releaseDraft($o);
        $this->store->forget();
    }

    /**
     * O que outra pessoa ou agente mudou no site depois que este pacote partiu dele.
     *
     * @return list<array<string, mixed>>
     */
    public function conflicts(Changeset $c): array
    {
        $out = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $o = $this->store->byId($r->objectId);
            if ($o === null) {
                continue;
            }
            $current = $this->store->current($o);
            if ($current !== $r->base) {
                $out[] = $this->conflict($o, $r->payload, $current);
            }
        }

        return [...$out, ...$this->extensions->conflicts($c)];
    }

    public function publish(Changeset $c, Actor $by): Changeset
    {
        if ($this->extensions->has($c)) {
            if ($c->status !== 'open') {
                throw new ToolError('changeset_closed', ['status' => $c->status]);
            }
            // Conferido de novo na transação. Aqui só evita ensaiar o que já se sabe que não entra.
            $conflicts = $this->conflicts($c);
            if ($conflicts !== []) {
                throw $this->conflictError($conflicts);
            }
        }
        // Trabalho que não cabe em transação (ensaio de plugins) acontece antes; se falhar, nada é publicado.
        $this->extensions->prepare($c, $by);
        try {
            $done = $this->db->tx(fn (): Changeset => $this->apply($c->publicId, $by));
        } catch (\Throwable $e) {
            $this->extensions->abort($c);
            throw $e;
        }

        return $done;
    }

    private function apply(string $publicId, Actor $by): Changeset
    {
        $c = $this->editable($publicId);
        $revisions = $this->store->stagedIn($c->id);
        if ($revisions === [] && !$this->extensions->has($c)) {
            throw new ToolError('changeset_empty');
        }
        $ids = array_map(static fn (Revision $r): int => $r->objectId, $revisions);
        sort($ids);
        if ($ids !== []) {
            // Sempre na mesma ordem: dois pacotes simultâneos esperam um pelo outro em vez de travar.
            $this->db->rows('SELECT id FROM {objects} WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE');
        }
        $conflicts = $this->conflicts($c);
        if ($conflicts !== []) {
            throw $this->conflictError($conflicts);
        }
        $now = Clock::sql();
        $this->db->update('changesets', ['status' => 'published', 'published_at' => $now, 'publish_at' => null, 'updated_at' => $now], ['id' => $c->id]);
        $this->extensions->begin($c, $by);
        $tags = $this->projector->apply($revisions, $now);
        $this->extensions->commit($c, $by);
        $this->store->forget();
        $this->purge($tags);

        return $this->byId($c->id);
    }

    /** Volta às versões anteriores com um pacote novo. O histórico não é apagado. */
    public function revert(Changeset $c, Actor $by, string $reason = ''): Changeset
    {
        if ($c->status !== 'published') {
            throw new ToolError('changeset_not_published', ['status' => $c->status]);
        }
        $back = $this->db->tx(function () use ($c, $by, $reason): Changeset {
            $this->db->value('SELECT id FROM {changesets} WHERE id = ? FOR UPDATE', [$c->id]);
            if ($this->byId($c->id)->status !== 'published') {
                throw new ToolError('changeset_not_published', ['status' => 'reverted']);
            }
            $conflicts = [];
            $back = $this->open(mb_substr($this->t->t('changeset.undo', ['title' => $c->title], $this->settings->str('site.locale')), 0, 190), $reason, $by, $c->id);
            foreach ($this->store->stagedIn($c->id) as $r) {
                $o = $this->store->byId($r->objectId);
                if ($o === null) {
                    continue;
                }
                $current = $this->store->current($o);
                if ($current !== $r->id) {
                    $conflicts[] = $this->conflict($o, $r->payload, $current);
                    continue;
                }
                $before = $r->base === null ? null : $this->store->revision($r->base);
                // Sem versão anterior, o objeto nasceu neste pacote: desfazer é tirá-lo do ar.
                $this->stage($back, $o, $before === null ? $r->payload : $before->payload, $before === null ? 'trash' : $before->operation);
            }
            if ($conflicts !== []) {
                throw $this->conflictError($conflicts);
            }
            $this->extensions->revert($c, $back, $by);

            return $back;
        });
        try {
            // Tudo já tinha voltado ao que era, por outro caminho: não há o que publicar.
            $done = $this->store->stagedIn($back->id) === [] && !$this->extensions->has($back) ? null : $this->publish($back, $by);
        } catch (\Throwable $e) {
            $this->discard($this->byId($back->id));
            throw $e;
        }
        $this->db->update('changesets', ['status' => 'reverted', 'updated_at' => Clock::sql()], ['id' => $c->id]);
        if ($done === null) {
            $this->discard($back);
        }

        return $done ?? $this->byId($back->id);
    }

    public function discard(Changeset $c): void
    {
        $this->db->tx(function () use ($c): void {
            $c = $this->editable($c->publicId);
            $this->db->update('changesets', ['status' => 'discarded', 'publish_at' => null, 'updated_at' => Clock::sql()], ['id' => $c->id]);
            foreach ($this->store->stagedIn($c->id) as $r) {
                $o = $this->store->byId($r->objectId);
                if ($o !== null) {
                    $this->projector->releaseDraft($o);
                }
            }
            $this->extensions->discard($c);
            $this->store->forget();
        });
    }

    /** Agenda a publicação para um instante em UTC. */
    public function schedule(Changeset $c, string $atUtc): void
    {
        $this->db->tx(function () use ($c, $atUtc): void {
            $c = $this->editable($c->publicId);
            if ($this->store->stagedIn($c->id) === [] && !$this->extensions->has($c)) {
                throw new ToolError('changeset_empty');
            }
            $this->db->update('changesets', ['publish_at' => $atUtc, 'updated_at' => Clock::sql()], ['id' => $c->id]);
            $this->projector->markScheduled($c->id, true);
            $this->queue->push(PublishJob::type(), ['changeset' => $c->publicId, 'at' => $atUtc], $atUtc, 5);
        });
    }

    public function unschedule(Changeset $c): void
    {
        $this->db->update('changesets', ['publish_at' => null, 'updated_at' => Clock::sql()], ['id' => $c->id]);
        $this->projector->markScheduled($c->id, false);
    }

    /**
     * @param list<string> $statuses
     *
     * @return list<array<string, mixed>> com o total de itens de cada um
     */
    public function list(array $statuses, int $limit, int $offset = 0): array
    {
        $in = implode(',', array_fill(0, count($statuses), '?'));

        return $this->db->rows("SELECT c.*, (SELECT COUNT(*) FROM {revisions} r WHERE r.changeset_id = c.id) + (SELECT COUNT(*) FROM {plugin_changes} x WHERE x.changeset_id = c.id) + (SELECT COUNT(*) FROM {staged_writes} w WHERE w.changeset_id = c.id) AS items FROM {changesets} c WHERE c.status IN ($in) ORDER BY COALESCE(c.published_at, c.created_at) DESC, c.id DESC LIMIT $limit OFFSET $offset", $statuses);
    }

    /** @param list<string> $statuses */
    public function count(array $statuses): int
    {
        return $this->db->int('SELECT COUNT(*) FROM {changesets} WHERE status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')', $statuses);
    }

    /**
     * Pacotes ainda não publicados que mudam este objeto. Depois de outra publicação dele, nenhum entra: vira conflito.
     *
     * @return list<Changeset> os agendados primeiro, por data
     */
    public function touching(StoredObject $o): array
    {
        return array_map(Changeset::from(...), $this->db->rows("SELECT c.* FROM {changesets} c JOIN {revisions} r ON r.changeset_id = c.id WHERE r.object_id = ? AND c.status = 'open' ORDER BY c.publish_at IS NULL, c.publish_at, c.id", [$o->id]));
    }

    /** O último pacote publicado que ainda pode ser desfeito pelo painel. */
    public function last(): ?Changeset
    {
        $r = $this->db->row("SELECT * FROM {changesets} WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT 1");

        return $r === null ? null : Changeset::from($r);
    }

    /** @param list<string> $tags */
    private function purge(array $tags): void
    {
        if ($tags === []) {
            return;
        }
        // A tarefa na fila entra na mesma transação: se o processo cair logo depois, a limpeza ainda acontece.
        $job = $this->queue->push(PurgeJob::type(), ['tags' => $tags]);
        $this->db->afterCommit(function () use ($tags, $job): void {
            $this->cache->purge($tags);
            $this->queue->cancel($job);
        });
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function conflict(StoredObject $o, array $payload, ?int $current): array
    {
        $r = $current === null ? null : $this->store->revision($current);
        $c = $r === null ? null : $this->byId($r->changesetId);

        return array_filter([
            'kind' => $o->kind, 'id' => $o->kind === 'entry' ? $o->publicId : null, 'handle' => $o->handle, 'title' => Data::str($payload, 'title', Data::str($payload, 'name')),
            'current_revision' => $r?->publicId, 'changed_by' => $c === null ? null : $this->actors->name($c->actorType, $c->actorId), 'changed_at' => Clock::iso($c?->publishedAt),
            'changeset_id' => $c?->publicId, 'changeset_title' => $c?->title,
        ], static fn (mixed $v): bool => $v !== null && $v !== '');
    }

    /** A ferramenta que mostra a versão atual de um objeto. template_save só com o nome não grava nada. */
    private static function reader(string $kind): string
    {
        return ['entry' => 'content_get', 'theme' => 'theme_get', 'template' => 'template_save', 'component' => 'component_get', 'type' => 'content_type_list', 'form' => 'form_list', 'icon' => 'icon_list'][$kind] ?? 'site_overview';
    }

    /** @param list<array<string, mixed>> $conflicts */
    private function conflictError(array $conflicts): ToolError
    {
        $f = $conflicts[0] ?? [];
        if (isset($f['changed_on_the_site'])) {
            return new ToolError('live_value_changed', ['title' => Data::str($f, 'title')], ['conflicts' => $conflicts]);
        }

        return new ToolError('revision_conflict', ['read' => self::reader(Data::str($f, 'kind')), 'title' => Data::str($f, 'title', Data::str($f, 'handle')), 'who' => Data::str($f, 'changed_by', '?'), 'when' => Data::str($f, 'changed_at')], ['conflicts' => $conflicts]);
    }
}
