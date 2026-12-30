<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Audit\Actor;
use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/** Ativar, desativar e voltar, para agentes e para o painel. Cada uma é um pacote de mudanças, com histórico e desfazer. */
final readonly class Operations
{
    public function __construct(private Db $db, private Versions $versions, private PluginChanges $changes, private Changesets $changesets, private Rehearsal $rehearsal, private Tables $tables, private Lifecycle $lifecycle, private Translator $t, private Settings $settings)
    {
    }

    /** @return array<string, mixed> */
    public function plugin(string $slug): array
    {
        return $this->versions->plugin($slug) ?? throw new ToolError('plugin_not_found', ['plugin' => mb_substr($slug, 0, 40)], ['available' => $this->db->column('SELECT slug FROM {plugins} ORDER BY slug')]);
    }

    /** @return array<string, mixed> */
    public function version(string $slug, string $which): array
    {
        $this->plugin($slug);

        return $this->versions->find($slug, $which) ?? throw new ToolError('plugin_version_not_found', ['plugin' => $slug, 'version' => $which === '' ? 'latest' : $which]);
    }

    public static function isLive(string $status): bool
    {
        return $status === 'probation' || $status === 'active';
    }

    /** @return array<string, mixed> */
    public function activate(string $slug, string $which, Actor $by): array
    {
        $v = $this->version($slug, $which);
        $p = $this->plugin($slug);
        if (self::isLive(Data::str($p, 'status')) && Data::int($p, 'active_version_id') === Data::int($v, 'id')) {
            return $this->state($slug) + ['note' => 'this version was already live'];
        }
        $c = $this->publish('activate', $v, Data::int($v, 'id'), false, $by);
        $blocked = $this->changes->wasBlocked();
        $steps = $this->changes->steps();
        $warnings = $this->changes->report(Data::int($v, 'id'))['warnings'];
        $seen = $blocked ? null : $this->rehearsal->visit();
        $p = $this->plugin($slug);
        if (Data::intOrNull($p, 'active_version_id') !== Data::int($v, 'id')) {
            // Passou no ensaio e falhou no ar: o vigia já voltou atrás.
            $i = $this->incidents(Data::int($p, 'id'), 1);
            throw new ToolError('plugin_failed_live', ['plugin' => $slug, 'version' => Data::str($v, 'version')], ['status' => $p['status'], 'untrusted_content' => ['incidents' => $i]]);
        }

        return $this->state($slug) + ['changeset_id' => $c->publicId, 'rehearsal' => ['ran' => !$blocked], 'home_page_status' => $seen] + ($warnings === [] ? [] : ['warnings' => $warnings]) + ($blocked ? [] : ['untrusted_content' => ['rehearsal_steps' => $this->brief($steps)]]);
    }

    /** @return array<string, mixed> */
    public function deactivate(string $slug, Actor $by): array
    {
        $p = $this->plugin($slug);
        if (!self::isLive(Data::str($p, 'status'))) {
            return $this->state($slug) + ['note' => 'it was not live'];
        }
        $c = $this->publish('deactivate', $p, null, true, $by);

        return $this->state($slug) + ['changeset_id' => $c->publicId];
    }

    /** @return array<string, mixed> */
    public function rollback(string $slug, string $which, bool $tables, Actor $by): array
    {
        $p = $this->plugin($slug);
        $id = $which !== '' ? Data::int($this->version($slug, $which), 'id') : $this->before($p);
        if ($id === null || $id === Data::intOrNull($p, 'active_version_id')) {
            throw new ToolError('plugin_nothing_before', ['plugin' => $slug]);
        }
        // Volta sem ensaio, então só para o que já esteve no ar.
        if ($this->db->value("SELECT 1 FROM {plugin_changes} x JOIN {changesets} c ON c.id = x.changeset_id WHERE x.plugin_id = ? AND x.version_id = ? AND c.status IN ('published', 'reverted') LIMIT 1", [$p['id'], $id]) === null) {
            throw new ToolError('plugin_never_live', ['plugin' => $slug, 'version' => $which]);
        }
        $copy = $this->tables->noted($slug);
        if ($tables && $copy === []) {
            throw new ToolError('plugin_no_table_copy', ['plugin' => $slug]);
        }
        $v = $this->versions->byId($id) ?? throw new ToolError('plugin_nothing_before', ['plugin' => $slug]);
        $c = $this->publish('rollback', $v, $id, true, $by);
        if ($tables) {
            $this->tables->restore($slug);
        }

        return $this->state($slug) + ['changeset_id' => $c->publicId] + ($tables ? ['tables_restored_to' => Clock::iso(Data::str($copy, 'at'))] : []);
    }

    /**
     * A versão a que o painel oferece voltar.
     *
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>|null
     */
    public function previous(array $p): ?array
    {
        return $this->versions->byId($this->before($p));
    }

    /**
     * Última versão que esteve no ar antes da atual.
     *
     * @param array<string, mixed> $p
     */
    private function before(array $p): ?int
    {
        $now = Data::intOrNull($p, 'active_version_id');
        $previous = Data::intOrNull($p, 'previous_version_id');
        if ($previous !== null && $previous !== $now) {
            return $previous;
        }
        $id = $this->db->int("SELECT x.before_version_id FROM {plugin_changes} x JOIN {changesets} c ON c.id = x.changeset_id WHERE x.plugin_id = ? AND x.before_version_id IS NOT NULL AND x.before_version_id <> ? AND c.status IN ('published', 'reverted') ORDER BY x.id DESC LIMIT 1", [$p['id'], $now ?? 0]);

        return $id === 0 ? null : $id;
    }

    /** @param array<string, mixed> $v plugin ou versão, com slug e name */
    private function publish(string $operation, array $v, ?int $versionId, bool $restores, Actor $by): Changeset
    {
        $title = $this->t->t('plugin.change.' . $operation, ['plugin' => Data::str($v, 'name'), 'version' => Data::str($v, 'version')], $this->settings->str('site.locale'));
        $c = $this->db->tx(function () use ($title, $v, $versionId, $restores, $by): Changeset {
            $c = $this->changesets->open(trim($title), '', $by);
            $this->changes->stage($c, Data::int($v, isset($v['plugin_id']) ? 'plugin_id' : 'id'), $versionId, $restores);

            return $c;
        });
        try {
            return $this->changesets->publish($c, $by);
        } catch (\Throwable $e) {
            $this->changesets->discard($c);
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    public function state(string $slug): array
    {
        $p = $this->plugin($slug);
        $live = $this->versions->byId(Data::intOrNull($p, 'active_version_id'));

        return array_filter([
            'plugin' => $slug, 'name' => $p['name'], 'status' => $p['status'], 'live_version' => $live['version'] ?? null,
            'probation_until' => $p['status'] === 'probation' ? Clock::iso(Data::str($p, 'probation_until')) : null, 'strict' => $p['status'] === 'probation' && Data::bool($p, 'strict') ? true : null,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @return list<array<string, mixed>> para agentes: a mensagem de um erro pode repetir texto que um visitante mandou */
    public function incidents(int $pluginId, int $limit): array
    {
        return array_map(static fn (array $i): array => array_filter([
            'at' => Clock::iso(Data::str($i, 'occurred_at')), 'version' => $i['version'] ?? null, 'kind' => $i['kind'], 'message' => mb_substr(Data::str($i, 'message'), 0, 500), 'file' => $i['file'], 'line' => Data::intOrNull($i, 'line'),
            'while' => $i['point'], 'request_path' => mb_substr(Data::str($i, 'request_path'), 0, 200), 'times' => Data::int($i, 'times'), 'result' => $i['action_taken'],
        ], static fn (mixed $v): bool => $v !== null && $v !== ''), $this->lifecycle->incidents($pluginId, $limit));
    }

    /**
     * Passos bem-sucedidos em uma linha; o resto, inteiro. O ensaio lê cópias das tabelas reais, então os passos
     * podem trazer texto de visitantes: só saem dentro de untrusted_content.
     *
     * @param list<array<string, mixed>> $steps
     *
     * @return list<mixed>
     */
    public function brief(array $steps): array
    {
        return array_map(static fn (array $s): mixed => array_diff_key($s, ['step' => 1, 'ok' => 1, 'ms' => 1, 'status' => 1]) === [] && $s['ok'] === true ? Data::str($s, 'step') . ': ok' . (isset($s['status']) ? ' (' . Data::int($s, 'status') . ')' : '') : $s, $steps);
    }
}
