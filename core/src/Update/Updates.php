<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\ToolError;
use AgentPress\Plugins\Manifest;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\System\DailyTask;

/** Procura versões, diz o que impede e agenda a troca. Correções de segurança entram sozinhas, se o proprietário não desligou. */
final readonly class Updates implements DailyTask
{
    public function __construct(
        private Channel $channel,
        private Keys $keys,
        private Paths $paths,
        private Settings $settings,
        private Queue $queue,
        private Db $db,
        private AuditLog $audit,
        private Report $report,
    ) {
    }

    /**
     * Situação guardada, sem procurar de novo.
     *
     * @return array{current: string, checked_at: string|null, available: array<string, mixed>|null, blocked_by: list<string>, running: string|null, last: array<string, mixed>|null, configured: bool}
     */
    public function status(): array
    {
        $seen = Data::toMap($this->settings->internal('update_check'));
        $new = Data::map($seen, 'release');
        $new = $new !== [] && version_compare(Data::str($new, 'version'), Version::CURRENT, '>') ? $new : null;
        $last = Data::toMap($this->settings->internal('update_last'));

        return [
            'current' => Version::CURRENT, 'checked_at' => Clock::iso(Data::strOrNull($seen, 'at')), 'available' => $new,
            'blocked_by' => $this->blockers($new), 'running' => $this->running(), 'last' => $last === [] ? null : $last, 'configured' => $this->keys->configured(),
        ];
    }

    /** Procura agora e guarda o que achou. */
    public function check(): ?Release
    {
        $r = $this->channel->newer();
        $this->settings->setInternal('update_check', ['at' => Clock::sql(), 'release' => $r === null ? null : ['version' => $r->version, 'security' => $r->security, 'published_at' => $r->publishedAt, 'notes' => $r->notes, 'min_php' => $r->minPhp, 'plugin_api' => $r->pluginApi, 'size' => $r->size]]);

        return $r;
    }

    /**
     * Agenda a atualização para a versão que está publicada agora.
     *
     * @return array{job_id: string, version: string}
     */
    public function start(string $version, Actor $by, bool $automatic = false): array
    {
        // Com a troca em prova, a versão anterior ainda pode voltar: começar outra apagaria essa saída.
        if ($this->running() !== null || Swap::trial($this->paths->public) !== null) {
            throw new ToolError('update_running');
        }
        $r = $this->check();
        if ($r === null) {
            throw new ToolError('update_not_newer', ['current' => Version::CURRENT]);
        }
        if ($version !== $r->version) {
            throw new ToolError('update_other_version', ['version' => $r->version]);
        }
        $blocked = $this->blockers(Data::map(Data::toMap($this->settings->internal('update_check')), 'release'));
        if ($blocked !== []) {
            throw new ToolError('update_blocked', [], ['blocked_by' => $blocked]);
        }
        file_put_contents($this->paths->storage('atualizacao') . '/versao.json', $r->signed);
        $job = $this->queue->push(UpdateJob::type(), ['version' => $r->version, 'automatic' => $automatic], maxAttempts: 5);
        $this->audit->write($by, 'system.update_requested', 'ok', ['version' => $r->version, 'automatic' => $automatic]);

        return ['job_id' => $job, 'version' => $r->version];
    }

    /**
     * O que impede a atualização por aqui. Os textos estão em update.blocker.<código>.
     *
     * @param array<string, mixed>|null $release
     *
     * @return list<string>
     */
    public function blockers(?array $release = null): array
    {
        $out = [];
        if (basename($this->paths->root) !== 'agentpress' || dirname($this->paths->root) !== $this->paths->public) {
            $out[] = 'not_a_package';
        } elseif (!is_writable($this->paths->public) || !is_writable($this->paths->root)) {
            $out[] = 'folder';
        }
        if (!$this->keys->configured()) {
            $out[] = 'keys';
        }
        $free = function_exists('disk_free_space') ? @disk_free_space($this->paths->public) : false;
        if ($free !== false && $free < 150_000_000) {
            $out[] = 'space';
        }
        if ($release !== null) {
            if (version_compare(PHP_VERSION, Data::str($release, 'min_php', '8.3.0'), '<')) {
                $out[] = 'php';
            }
            foreach ($this->db->column("SELECT v.manifest FROM {plugins} p JOIN {plugin_versions} v ON v.id = p.active_version_id WHERE p.status = 'active'") as $m) {
                if (!Manifest::compatible(Data::str(Json::map($m), 'api', '1.0'), Data::str($release, 'plugin_api', '1.0'))) {
                    $out[] = 'plugins';
                    break;
                }
            }
        }

        return $out;
    }

    private function running(): ?string
    {
        $j = $this->db->value("SELECT public_id FROM {jobs} WHERE type = ? AND status IN ('queued', 'running') ORDER BY id DESC LIMIT 1", [UpdateJob::type()]);

        return $j === null ? null : Data::toStr($j);
    }

    public function daily(): void
    {
        if (!$this->keys->configured()) {
            return;
        }
        if ($this->running() === null && Swap::trial($this->paths->public) === null) {
            // O que sobrou de uma versão que não entrou.
            Swap::remove($this->paths->public . '/agentpress-nova');
        }
        $r = $this->check();
        if ($r === null || !$r->security) {
            return;
        }
        $last = Data::toMap($this->settings->internal('update_last'));
        // Uma versão que já entrou e saiu por defeito não entra de novo sozinha. As outras falhas podem ter passado.
        $broken = Data::str($last, 'version') === $r->version && Data::bool($last, 'ran');
        if ($this->settings->bool('system.auto_security_updates') && !$broken && $this->status()['blocked_by'] === []) {
            $this->start($r->version, Actor::system(), true);
        } else {
            $this->report->securityWaiting($r->version);
        }
    }
}
