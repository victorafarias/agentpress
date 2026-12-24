<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Log\Redactor;
use AgentPress\Mail\Mailer;
use AgentPress\Settings\Settings;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\System\DailyTask;
use AgentPress\Users\Users;

/** O que acontece com um plugin depois de ativado: observação, incidentes e volta automática. */
final readonly class Lifecycle implements DailyTask
{
    public const PROBATION_HOURS = 24;
    /** Sem ensaio possível, a observação é mais longa. */
    public const STRICT_HOURS = 72;

    /** Fora da observação, falhas seguidas em uma rota, tarefa ou ferramenta só desligam o plugin na terceira. */
    private const TOLERANCE = 3;
    private const WINDOW = '-10 minutes';

    public function __construct(
        private Db $db,
        private Versions $versions,
        private PageCache $cache,
        private AuditLog $audit,
        private Mailer $mailer,
        private Users $users,
        private Config $config,
        private Settings $settings,
        private Translator $t,
    ) {
    }

    /**
     * Registra a falha e decide o que fazer.
     *
     * @param array<string, mixed> $f plugin_id, version_id, kind, message, file, line, point, path e contained (a requisição sobreviveu) e dead (o processo sumiu sem explicação)
     *
     * @return string logged, reverted ou quarantined
     */
    public function failed(array $f): string
    {
        $p = $this->db->row('SELECT * FROM {plugins} WHERE id = ?', [Data::int($f, 'plugin_id')]);
        if ($p === null) {
            return 'logged';
        }
        $kind = Data::str($f, 'kind', 'fatal');
        $message = Redactor::text(Data::str($f, 'message'));
        $f['message'] = $message !== '' ? $message : $this->t->t('incident.' . $kind, [], $this->settings->str('site.locale'));
        $current = Data::int($p, 'active_version_id') === Data::int($f, 'version_id');
        $action = $current && $this->mustStop($p, $f) ? $this->stop($p, Data::int($f, 'version_id')) : 'logged';
        $this->incident($p, $f, $action);
        if ($action !== 'logged') {
            $this->announce($p, $f, $action);
        }

        return $action;
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $f
     */
    private function mustStop(array $p, array $f): bool
    {
        if (Data::str($f, 'kind') === 'integrity') {
            return true;
        }
        if (Data::str($p, 'status') === 'probation' && Data::str($p, 'probation_until') > Clock::sql()) {
            return true;
        }
        if (Data::bool($f, 'contained')) {
            return false;
        }
        // Estável há mais de um dia. Se a falha atinge as páginas do site, sai na hora; se atinge só o que é do próprio plugin, espera repetir.
        // Também espera quando só se sabe que o processo sumiu: pode ter sido o servidor sendo reiniciado.
        if (!Data::bool($f, 'dead') && preg_match('/^(route|job|event|schedule|tool) /', Data::str($f, 'point')) !== 1) {
            return true;
        }

        return $this->db->int("SELECT COALESCE(SUM(times), 0) FROM {plugin_incidents} WHERE plugin_id = ? AND version_id = ? AND kind IN ('fatal','timeout','memory','exit') AND occurred_at > ? AND action_taken = 'logged'", [$p['id'], $f['version_id'], Clock::sql(self::WINDOW)]) + 1 >= self::TOLERANCE;
    }

    /**
     * Volta à versão anterior; sem uma que sirva, desliga. Só age se a versão que falhou ainda é a que está no ar:
     * duas requisições que falham juntas não derrubam também a versão boa.
     *
     * @param array<string, mixed> $p
     */
    private function stop(array $p, int $failed): string
    {
        $before = $this->versions->byId(Data::intOrNull($p, 'previous_version_id'));
        if ($before !== null) {
            $a = $this->versions->active($before);
            if ($this->versions->altered($a->dir, $a->files, $a->treeHash) !== null) {
                $before = null;
            }
        }
        $done = $this->db->exec(
            'UPDATE {plugins} SET status = ?, active_version_id = ?, previous_version_id = NULL, probation_until = ?, strict = 0, updated_at = ? WHERE id = ? AND active_version_id = ?',
            [$before === null ? 'quarantined' : 'probation', $before['id'] ?? null, $before === null ? null : Clock::sql('+' . self::PROBATION_HOURS . ' hours'), Clock::sql(), $p['id'], $failed],
        );
        // As páginas em cache podem ter blocos e scripts da versão que saiu.
        $this->cache->clear();
        if ($done !== 1) {
            return 'logged';
        }
        // No Registro, a mudança que só levava este plugin aparece como desfeita.
        $this->db->exec(
            "UPDATE {changesets} SET status = 'reverted', updated_at = ? WHERE status = 'published' AND id = (SELECT MAX(changeset_id) FROM {plugin_changes} WHERE plugin_id = ? AND version_id = ?) AND id NOT IN (SELECT changeset_id FROM {revisions})",
            [Clock::sql(), $p['id'], $failed],
        );

        return $before === null ? 'quarantined' : 'reverted';
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $f
     */
    private function incident(array $p, array $f, string $action): void
    {
        $same = [$p['id'], $f['version_id'], $f['kind'], Data::str($f, 'point'), Data::str($f, 'file'), Data::int($f, 'line'), Clock::sql(self::WINDOW)];
        if ($action === 'logged' && $this->db->exec("UPDATE {plugin_incidents} SET times = times + 1 WHERE plugin_id = ? AND version_id = ? AND kind = ? AND COALESCE(point, '') = ? AND COALESCE(file, '') = ? AND COALESCE(line, 0) = ? AND occurred_at > ? ORDER BY id DESC LIMIT 1", $same) === 1) {
            return;
        }
        $this->db->insert('plugin_incidents', [
            'plugin_id' => $p['id'], 'version_id' => $f['version_id'], 'kind' => $f['kind'], 'message' => mb_substr(Data::str($f, 'message'), 0, 2000), 'file' => $f['file'] ?? null, 'line' => $f['line'] ?? null,
            'point' => mb_substr(Data::str($f, 'point'), 0, 160), 'request_path' => mb_substr(Data::str($f, 'path'), 0, 500), 'action_taken' => $action, 'occurred_at' => Clock::sql(),
        ]);
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $f
     */
    private function announce(array $p, array $f, string $action): void
    {
        $v = $this->versions->byId(Data::int($f, 'version_id'));
        $this->audit->write(Actor::system(), 'plugin.' . $action, 'ok', ['version' => Data::str($v ?? [], 'version'), 'kind' => $f['kind'], 'file' => $f['file'] ?? null, 'line' => $f['line'] ?? null], 'plugin', Data::str($p, 'public_id'));
        $owner = $this->users->owner();
        if ($owner !== null) {
            $where = Data::str($f, 'file') === '' ? Data::str($f, 'point') : Data::str($f, 'file') . ':' . Data::int($f, 'line');
            $this->mailer->notify($owner->email, 'mail.plugin_' . $action, ['plugin' => Data::str($p, 'name'), 'version' => Data::str($v ?? [], 'version'), 'message' => mb_substr(Data::str($f, 'message'), 0, 300), 'where' => $where], $owner->locale, $this->config->url() . '/painel/plugins/' . Data::str($p, 'slug'));
        }
    }

    /** Terminou a observação sem incidente: a versão passa a ser a estável. */
    public function promote(): void
    {
        $this->db->exec("UPDATE {plugins} SET status = 'active', probation_until = NULL, strict = 0, updated_at = ? WHERE status = 'probation' AND probation_until <= ?", [Clock::sql(), Clock::sql()]);
    }

    /** @return list<array<string, mixed>> */
    public function incidents(int $pluginId, int $limit = 20): array
    {
        return $this->db->rows("SELECT i.*, v.version FROM {plugin_incidents} i LEFT JOIN {plugin_versions} v ON v.id = i.version_id WHERE i.plugin_id = ? ORDER BY i.id DESC LIMIT $limit", [$pluginId]);
    }

    public function daily(): void
    {
        $this->promote();
        $this->db->exec('DELETE FROM {plugin_incidents} WHERE occurred_at < ?', [Clock::sql('-180 days')]);
    }
}
