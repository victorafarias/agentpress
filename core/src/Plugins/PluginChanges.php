<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changeset;
use AgentPress\Content\ChangesetExtensions;
use AgentPress\Content\ObjectStore;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Emergency;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mail\Mailer;
use AgentPress\Mcp\ToolError;
use AgentPress\Plugin\Events;
use AgentPress\Queue\Queue;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Users\Users;
use Psr\Container\ContainerInterface;

/**
 * Plugins dentro de um pacote de mudanças. Ativar, desativar e voltar passam todos por aqui, então código e
 * conteúdo entram e saem juntos.
 */
final class PluginChanges implements ChangesetExtensions
{
    /** @var resource|null trava de uma ativação por vez */
    private $lock;
    /** @var list<string> plugins cujas tabelas foram migradas por este pacote */
    private array $migrated = [];
    private bool $blocked = false;
    /** @var list<array<string, mixed>> passos do último ensaio */
    private array $steps = [];

    public function __construct(
        private readonly Db $db,
        private readonly Versions $versions,
        private readonly Tables $tables,
        private readonly Rehearsal $rehearsal,
        private readonly Catalog $catalog,
        private readonly ObjectStore $store,
        private readonly PageCache $cache,
        private readonly Queue $queue,
        private readonly AuditLog $audit,
        private readonly Mailer $mailer,
        private readonly Users $users,
        private readonly Config $config,
        private readonly Paths $paths,
        private readonly Emergency $emergency,
        private readonly Bus $bus,
        private readonly ContainerInterface $services,
    ) {
    }

    /** Pedido só na hora: a checagem dos blocos usa menus e formulários, que por sua vez usam pacotes de mudança. */
    private function checker(): Checker
    {
        return Kernel::service($this->services, Checker::class);
    }

    /** Anota no pacote o que fazer com um plugin. Repetir troca a anotação anterior. */
    public function stage(Changeset $c, int $pluginId, ?int $versionId, bool $restores = false): void
    {
        $this->db->exec('DELETE FROM {plugin_changes} WHERE changeset_id = ? AND plugin_id = ?', [$c->id, $pluginId]);
        $this->db->insert('plugin_changes', ['changeset_id' => $c->id, 'plugin_id' => $pluginId, 'operation' => $versionId === null ? 'deactivate' : 'activate', 'version_id' => $versionId, 'restores' => $restores ? 1 : 0]);
        $this->db->update('changesets', ['updated_at' => Clock::sql()], ['id' => $c->id]);
        $this->catalog->forget();
    }

    /** @return list<array<string, mixed>> */
    private function rows(Changeset $c): array
    {
        return $this->db->rows('SELECT c.*, p.slug, p.name, p.public_id AS plugin_public_id, p.active_version_id, v.version, v.public_id AS version_public_id FROM {plugin_changes} c JOIN {plugins} p ON p.id = c.plugin_id LEFT JOIN {plugin_versions} v ON v.id = c.version_id WHERE c.changeset_id = ? ORDER BY p.slug', [$c->id]);
    }

    public function has(Changeset $c): bool
    {
        return $this->db->value('SELECT 1 FROM {plugin_changes} WHERE changeset_id = ? LIMIT 1', [$c->id]) !== null;
    }

    /** Código só entra ou sai do ar pela mão de quem pode escrevê-lo. */
    public function scopes(Changeset $c): array
    {
        return $this->has($c) ? ['code:write'] : [];
    }

    public function conflicts(Changeset $c): array
    {
        return [];
    }

    public function describe(Changeset $c, bool $full = false): array
    {
        return array_map(static fn (array $r): array => array_filter(['kind' => 'plugin', 'handle' => $r['slug'], 'title' => $r['name'], 'operation' => $r['operation'], 'version' => $r['version'], 'version_id' => $r['version_public_id']], static fn (mixed $v): bool => $v !== null), $this->rows($c));
    }

    /** Resultado do ensaio da última publicação feita por este objeto. */
    public function wasBlocked(): bool
    {
        return $this->blocked;
    }

    /** @return list<array<string, mixed>> */
    public function steps(): array
    {
        return $this->steps;
    }

    public function prepare(Changeset $c, Actor $by): void
    {
        $rows = $this->rows($c);
        [$this->migrated, $this->blocked, $this->steps] = [[], false, []];
        if ($rows === []) {
            return;
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        $this->acquire();
        try {
            $new = $trial = [];
            foreach ($rows as $r) {
                if ($r['operation'] !== 'activate') {
                    continue;
                }
                if ($this->emergency->safeMode()) {
                    throw new ToolError('plugin_safe_mode');
                }
                $p = $this->ready($r);
                $new[$p->slug] = $p;
                if (!Data::bool($r, 'restores')) {
                    $trial[$p->slug] = $this->versions->active($this->versions->byId($p->versionId) ?? [], trial: true);
                }
            }
            if ($trial !== []) {
                $this->rehearse($c, $trial, array_values(array_map(static fn (array $r): string => Data::str($r, 'slug'), array_filter($rows, static fn (array $r): bool => $r['operation'] === 'deactivate'))));
            }
            foreach ($new as $slug => $p) {
                if ($this->tables->migrate($p) !== []) {
                    $this->migrated[] = $slug;
                }
            }
        } catch (\Throwable $e) {
            $this->abort($c);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $r
     */
    private function ready(array $r): ActivePlugin
    {
        $v = $this->versions->byId(Data::intOrNull($r, 'version_id')) ?? throw new ToolError('plugin_version_not_found', ['plugin' => Data::str($r, 'slug'), 'version' => '?']);
        $p = $this->versions->active($v);
        $altered = $this->versions->altered($p->dir, $p->files, $p->treeHash, true);
        if ($altered !== null) {
            throw new ToolError('plugin_altered', ['plugin' => $p->slug, 'version' => $p->version, 'file' => $altered]);
        }
        // Confere de novo: as regras podem ter mudado desde que a versão foi escrita.
        $report = $this->checker()->check($p->slug, $this->versions->contents($v));
        if ($report['errors'] !== []) {
            throw new ToolError('plugin_check_failed', ['plugin' => $p->slug, 'n' => count($report['errors'])], ['errors' => array_slice($report['errors'], 0, 20)]);
        }

        return $p;
    }

    /**
     * @param array<string, ActivePlugin> $trial
     * @param list<string> $off
     */
    private function rehearse(Changeset $c, array $trial, array $off): void
    {
        foreach ($trial as $p) {
            $this->tables->rehearse($p);
        }
        $pages = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            if (isset($r->payload['type'], $r->payload['path']) && $r->operation === 'upsert') {
                $pages[] = Data::str($r->payload, 'path');
            }
        }
        try {
            $r = $this->rehearsal->run($trial, $off, $c->id, array_slice($pages, 0, 5));
        } finally {
            foreach ($trial as $p) {
                $this->tables->drop($p->slug, 'y');
            }
        }
        [$this->blocked, $this->steps] = [$r['blocked'], $r['steps']];
        foreach ($trial as $slug => $p) {
            $this->versions->rehearsed($p->versionId, ['ok' => $r['ok'], 'blocked' => $r['blocked'], 'at' => Clock::iso(Clock::sql()), 'steps' => $r['steps'], 'summary' => $r['summaries'][$slug] ?? []]);
        }
        if (!$r['ok']) {
            $failed = array_values(array_filter($r['steps'], static fn (array $s): bool => $s['ok'] !== true));
            throw new ToolError('plugin_rehearsal_failed', ['plugin' => implode(', ', array_keys($trial)), 'n' => count($failed)], ['passed_steps' => count($r['steps']) - count($failed), 'untrusted_content' => ['failed_steps' => array_slice($failed, 0, 8)]]);
        }
    }

    /**
     * Checagem de uma versão com as regras de hoje.
     *
     * @return array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    public function report(int $versionId): array
    {
        $v = $this->versions->byId($versionId) ?? [];

        return $this->checker()->check(Data::str($v, 'slug'), $this->versions->contents($v));
    }

    /**
     * Ensaio sem publicar, para plugin_check.
     *
     * @return array{ok: bool, blocked: bool, steps: list<array<string, mixed>>, summaries: array<string, array<string, mixed>>}
     */
    public function dryRun(int $versionId, ?int $changesetId): array
    {
        $p = $this->versions->active($this->versions->byId($versionId) ?? [], trial: true);
        $this->acquire();
        try {
            $this->tables->rehearse($p);
            $r = $this->rehearsal->run([$p->slug => $p], [], $changesetId);
            $this->versions->rehearsed($versionId, ['ok' => $r['ok'], 'blocked' => $r['blocked'], 'at' => Clock::iso(Clock::sql()), 'steps' => $r['steps'], 'summary' => $r['summaries'][$p->slug] ?? []]);

            return $r;
        } finally {
            $this->tables->drop($p->slug, 'y');
            $this->release();
        }
    }

    public function begin(Changeset $c, Actor $by): void
    {
    }

    public function commit(Changeset $c, Actor $by): void
    {
        $rows = $this->rows($c);
        $this->db->afterCommit(fn () => $this->tell($c));
        if ($rows === []) {
            return;
        }
        $done = [];
        foreach ($rows as $r) {
            $p = $this->db->row('SELECT * FROM {plugins} WHERE id = ? FOR UPDATE', [$r['plugin_id']]) ?? [];
            $live = in_array(Data::str($p, 'status'), ['probation', 'active'], true) ? Data::intOrNull($p, 'active_version_id') : null;
            $on = $r['operation'] === 'activate';
            $new = $on ? Data::intOrNull($r, 'version_id') : null;
            $this->db->update('plugin_changes', ['before_version_id' => $live], ['id' => $r['id']]);
            // Reativar a mesma versão não pode torná-la destino da própria reversão.
            $previous = $live === $new ? Data::intOrNull($p, 'previous_version_id') : ($on ? $live : null);
            $this->db->update('plugins', [
                'status' => $on ? 'probation' : 'inactive', 'active_version_id' => $new, 'previous_version_id' => $previous, 'strict' => $on && $this->blocked ? 1 : 0,
                'probation_until' => $on ? Clock::sql('+' . ($this->blocked ? Lifecycle::STRICT_HOURS : Lifecycle::PROBATION_HOURS) . ' hours') : null, 'updated_at' => Clock::sql(),
            ], ['id' => $r['plugin_id']]);
            $this->audit->write($by, $on ? 'plugin.activated' : 'plugin.deactivated', 'ok', array_filter(['version' => $r['version'], 'rehearsal' => $on ? ($this->blocked ? 'blocked' : 'ok') : null]), 'plugin', Data::str($r, 'plugin_public_id'), $c->id);
            $done[] = ['on' => $on, 'name' => Data::str($r, 'name'), 'slug' => Data::str($r, 'slug'), 'version' => Data::str($r, 'version')];
        }
        $this->db->afterCommit(function () use ($done): void {
            $this->catalog->forget();
            $this->cache->clear();
            $this->release();
            $this->queue->pushOnce(TickJob::type(), Clock::sql('+1 minute'));
            $owner = $this->users->owner();
            foreach ($done as $d) {
                if ($owner !== null) {
                    $this->mailer->notify($owner->email, $d['on'] ? 'mail.plugin_activated' : 'mail.plugin_deactivated', ['plugin' => $d['name'], 'version' => $d['version']], $owner->locale, $this->config->url() . '/painel/plugins/' . $d['slug']);
                }
            }
        });
    }

    /** Conta aos plugins o que acabou de ir ao ar. */
    private function tell(Changeset $c): void
    {
        if ($this->catalog->plugins() === []) {
            return;
        }
        $items = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $o = $this->store->byId($r->objectId);
            $items[] = array_filter(['kind' => $o->kind ?? '', 'id' => $o->publicId ?? '', 'handle' => $o->handle ?? '', 'title' => Data::str($r->payload, 'title'), 'path' => Data::str($r->payload, 'path'), 'operation' => $r->operation], static fn (string $v): bool => $v !== '');
        }
        $this->bus->emit(Events::CHANGESET_PUBLISHED, ['changeset_id' => $c->publicId, 'title' => $c->title, 'items' => array_slice($items, 0, 200)]);
    }

    public function abort(Changeset $c): void
    {
        foreach ($this->migrated as $slug) {
            $this->tables->restore($slug);
        }
        $this->migrated = [];
        $this->release();
    }

    public function revert(Changeset $c, Changeset $back, Actor $by): void
    {
        foreach ($this->rows($c) as $r) {
            $now = Data::intOrNull($r, 'active_version_id');
            $was = Data::intOrNull($r, 'before_version_id');
            $did = $r['operation'] === 'activate' ? Data::intOrNull($r, 'version_id') : null;
            if ($now === $was) {
                // A reversão automática já fez este trabalho.
                continue;
            }
            if ($now !== $did) {
                throw new ToolError('plugin_changed_since', ['plugin' => Data::str($r, 'slug')]);
            }
            $this->stage($back, Data::int($r, 'plugin_id'), $was, true);
        }
    }

    public function discard(Changeset $c): void
    {
        $slugs = array_map(static fn (array $r): string => Data::str($r, 'slug'), $this->rows($c));
        // Apagar tabela encerra a transação no MySQL: só depois dela.
        $this->db->afterCommit(function () use ($slugs): void {
            foreach ($slugs as $slug) {
                $this->tables->drop($slug, 'y');
            }
        });
        $this->catalog->forget();
    }

    public function preview(Changeset $c): void
    {
        foreach ($this->rows($c) as $r) {
            $v = $r['operation'] === 'activate' ? $this->versions->byId(Data::intOrNull($r, 'version_id')) : null;
            if ($v !== null && $v['check_status'] === 'passed') {
                $this->tables->rehearse($this->versions->active($v, trial: true));
            }
        }
    }

    private function acquire(): void
    {
        $h = @fopen($this->paths->storage('plugins') . '/ativacao', 'c');
        if ($h === false) {
            return;
        }
        if (!flock($h, LOCK_EX | LOCK_NB, $busy) && $busy === 1) {
            fclose($h);
            throw new ToolError('plugin_busy');
        }
        $this->lock = $h;
    }

    private function release(): void
    {
        if ($this->lock !== null) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
            $this->lock = null;
        }
    }
}
