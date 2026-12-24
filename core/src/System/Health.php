<?php

declare(strict_types=1);

namespace AgentPress\System;

use AgentPress\Audit\AuditLog;
use AgentPress\Backup\Backups;
use AgentPress\Database\Db;
use AgentPress\Kernel\Emergency;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Update\Updates;

/** Situação do sistema, usada pelo painel e por site_diagnose. */
final readonly class Health
{
    public function __construct(private Db $db, private Paths $paths, private Emergency $emergency, private Settings $settings, private AuditLog $audit, private Backups $backups, private Updates $updates)
    {
    }

    /** @return list<array{nome: string, tipo: string, texto: string, params: array<string, string|int>}> */
    public function checks(): array
    {
        $out = [];
        $add = static function (string $name, string $kind, string $text, array $params = []) use (&$out): void {
            /** @var array<string, string|int> $params */
            $out[] = ['nome' => 'health.' . $name, 'tipo' => $kind, 'texto' => 'health.' . $text, 'params' => $params];
        };
        $add('version', 'ok', 'value', ['value' => Version::CURRENT . ', PHP ' . PHP_VERSION]);
        $cron = Data::toStr($this->settings->internal('cron_last'));
        $fresh = $cron !== '' && $cron > Clock::sql('-1 hour');
        $add('cron', $fresh ? 'ok' : 'atencao', $fresh ? 'cron_ok' : 'cron_missing');
        $late = $this->db->int("SELECT COUNT(*) FROM {jobs} WHERE status = 'queued' AND run_at < ?", [Clock::sql('-30 minutes')]);
        $add('queue', $late > 0 ? 'atencao' : 'ok', $late > 0 ? 'queue_late' : 'queue_ok', ['n' => $late]);
        $failed = $this->db->int("SELECT COUNT(*) FROM {jobs} WHERE status = 'failed' AND type = 'mail.send' AND finished_at > ?", [Clock::sql('-7 days')]);
        $add('mail', $failed > 0 ? 'falha' : 'ok', $failed > 0 ? 'mail_failed' : 'mail_ok', ['n' => $failed]);
        $writable = is_writable($this->paths->storage()) && (is_writable($this->paths->media()) || (!is_dir($this->paths->media()) && is_writable($this->paths->public)));
        $add('disk', $writable ? 'ok' : 'falha', $writable ? 'disk_ok' : 'disk_readonly');
        if ($this->emergency->safeMode()) {
            $add('safe_mode', 'atencao', 'safe_mode_on');
        }
        $plugins = $this->db->row("SELECT COUNT(*) AS n, COALESCE(SUM(status = 'quarantined'), 0) AS off FROM {plugins}") ?? [];
        if (Data::int($plugins, 'n') > 0) {
            $off = Data::int($plugins, 'off');
            $recent = $this->db->int('SELECT COALESCE(SUM(times), 0) FROM {plugin_incidents} WHERE occurred_at > ?', [Clock::sql('-7 days')]);
            $add('plugins', $off > 0 ? 'falha' : ($recent > 0 ? 'atencao' : 'ok'), $off > 0 ? 'plugins_off' : ($recent > 0 ? 'plugins_incidents' : 'plugins_ok'), ['n' => $off > 0 ? $off : $recent]);
        }
        $copy = $this->backups->all()[0] ?? null;
        $old = $copy === null || $copy['created_at'] < Clock::sql('-30 days');
        $add('backup', $old ? 'atencao' : 'ok', $copy === null ? 'backup_none' : ($old ? 'backup_old' : 'backup_ok'));
        $update = $this->updates->status();
        if ($update['configured']) {
            $new = $update['available'];
            $security = $new !== null && Data::bool($new, 'security');
            $add('update', $security ? 'falha' : ($new !== null ? 'atencao' : 'ok'), $security ? 'update_security' : ($new !== null ? 'update_new' : 'update_ok'), ['version' => $new === null ? '' : Data::str($new, 'version')]);
        }
        $last = Data::toMap($this->settings->internal('audit_check'));
        if ($last !== []) {
            $ok = Data::bool($last, 'ok');
            $add('audit', $ok ? 'ok' : 'falha', $ok ? 'audit_ok' : 'audit_broken', ['at' => Data::str($last, 'at')]);
        }

        return $out;
    }

    /** Confere a corrente da auditoria e guarda o resultado para o painel. */
    public function checkAudit(): bool
    {
        $r = $this->audit->verify();
        $this->settings->setInternal('audit_check', ['ok' => $r['ok'], 'problem' => $r['problem'], 'at' => (string) $r['at'], 'when' => Clock::sql()]);

        return $r['ok'];
    }
}
