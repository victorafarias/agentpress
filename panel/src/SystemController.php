<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Backup\BackupJob;
use AgentPress\Backup\Backups;
use AgentPress\Database\Db;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Kernel\Emergency;
use AgentPress\Kernel\Paths;
use AgentPress\Log\Redactor;
use AgentPress\Mail\Mailer;
use AgentPress\Mail\SendMail;
use AgentPress\Mcp\ToolError;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\System\Health;
use AgentPress\System\PhpCli;
use AgentPress\Update\Updates;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** Saúde do sistema, e-mail e tarefas que falharam. O e-mail é configurado aqui para a senha não passar por um agente. */
final class SystemController extends PanelController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Mailer $mailer,
        private readonly Db $db,
        private readonly AuditLog $audit,
        private readonly Health $health,
        private readonly Paths $paths,
        private readonly Emergency $emergency,
        private readonly Backups $backups,
        private readonly Updates $updates,
        private readonly Queue $queue,
    ) {
    }

    #[Route('GET', '/painel/sistema', 'panel', 'viewer')]
    public function show(): Response
    {
        $ok = $this->ctx->query('ok');

        return $this->page($ok === '' ? null : ['ok' => true, 'texto' => ['copia' => 'backup.ok_requested', 'apagada' => 'backup.ok_deleted', 'atualizar' => 'update.ok_requested', 'procurar' => 'update.ok_checked', 'reenviado' => 'system.mail_retried', 'dispensado' => 'system.mail_dismissed'][$ok] ?? 'account.ok_saved', 'params' => []]);
    }

    #[Route('POST', '/painel/sistema/copias', 'panel', 'admin')]
    public function backup(): Response
    {
        return $this->attempt(fn () => $this->backups->request('user', $this->ctx->actor()), 'copia');
    }

    /** O arquivo leva a chave que decifra os segredos do site: só o proprietário baixa, com a senha conferida há pouco. */
    #[Route('GET', '/painel/sistema/copias/{id}/baixar', 'panel', 'owner', true)]
    public function download(string $id): Response
    {
        $f = $this->backups->file($id) ?? throw new HttpError(404, 'error.not_found');
        $this->audit->write($this->ctx->actor(), 'system.backup_downloaded', 'ok', ['backup' => $id]);
        $r = new BinaryFileResponse($f, 200, ['Content-Type' => 'application/x-tar', 'Cache-Control' => 'private, no-store'], false);

        return $r->setContentDisposition('attachment', 'copia-' . $id . '.tar');
    }

    #[Route('POST', '/painel/sistema/copias/{id}/apagar', 'panel', 'owner', true)]
    public function deleteBackup(string $id): Response
    {
        if (!$this->backups->delete($id)) {
            throw new HttpError(404, 'error.not_found');
        }
        $this->audit->write($this->ctx->actor(), 'system.backup_deleted', 'ok', ['backup' => $id]);

        return $this->redirect('/painel/sistema', 'apagada');
    }

    #[Route('POST', '/painel/sistema/procurar', 'panel', 'admin')]
    public function checkUpdate(): Response
    {
        return $this->attempt(fn () => $this->updates->check(), 'procurar');
    }

    #[Route('POST', '/painel/sistema/atualizar', 'panel', 'admin', true)]
    public function update(): Response
    {
        return $this->attempt(fn () => $this->updates->start($this->ctx->post('versao'), $this->ctx->actor()), 'atualizar');
    }

    #[Route('POST', '/painel/sistema/seguranca', 'panel', 'owner')]
    public function automatic(): Response
    {
        $on = $this->ctx->post('sozinhas') === '1';
        $this->settings->set('system.auto_security_updates', $on);
        $this->audit->write($this->ctx->actor(), 'settings.updated', 'ok', ['system.auto_security_updates' => $on]);

        return $this->redirect('/painel/sistema', 'saved');
    }

    private function attempt(\Closure $do, string $done): Response
    {
        try {
            $do();
        } catch (ToolError $e) {
            return $this->page(['ok' => false, 'texto' => 'tool.' . $e->error, 'params' => $e->params], 409);
        }

        return $this->redirect('/painel/sistema', $done);
    }

    #[Route('POST', '/painel/sistema/email', 'panel', 'admin', true)]
    public function mail(): Response
    {
        $c = $this->ctx;
        $from = Text::email($c->post('from_address')) ?? '';
        $this->settings->set('mail.transport', $c->post('transport') === 'smtp' ? 'smtp' : 'hosting');
        $this->settings->set('mail.from_address', $from);
        $this->settings->set('mail.smtp_host', trim($c->post('host')));
        $this->settings->set('mail.smtp_port', max(1, min(65535, (int) $c->post('port'))));
        $this->settings->set('mail.smtp_user', trim($c->post('user')));
        if ($c->post('smtp_password') !== '') {
            $this->settings->set('mail.smtp_password', $c->post('smtp_password'));
            Redactor::register($c->post('smtp_password'));
        }
        $this->audit->write($c->actor(), 'settings.mail_updated', 'ok', ['transport' => $c->post('transport')]);
        if ($c->post('acao') !== 'testar') {
            return $this->redirect('/painel/sistema', 'saved');
        }
        try {
            $this->mailer->send($c->user()->email, $this->t('mail.test_subject'), $this->t('mail.test_body'));

            return $this->page(['ok' => true, 'texto' => 'mail.test_ok', 'params' => ['email' => $c->user()->email]]);
        } catch (\Throwable $e) {
            return $this->page(['ok' => false, 'texto' => 'mail.test_failed', 'params' => ['cause' => mb_substr(Redactor::text($e->getMessage()), 0, 400)]], 422);
        }
    }

    #[Route('POST', '/painel/sistema/emails/{id}/reenviar', 'panel', 'admin')]
    public function retryMail(string $id): Response
    {
        if (!$this->queue->retry(SendMail::type(), $id)) {
            throw new HttpError(404, 'error.not_found');
        }
        $this->audit->write($this->ctx->actor(), 'system.mail_retried', 'ok', ['job' => $id]);

        return $this->redirect('/painel/sistema', 'reenviado');
    }

    #[Route('POST', '/painel/sistema/emails/{id}/dispensar', 'panel', 'admin')]
    public function dismissMail(string $id): Response
    {
        if ($this->queue->dismiss(SendMail::type(), $id) === 0) {
            throw new HttpError(404, 'error.not_found');
        }
        $this->audit->write($this->ctx->actor(), 'system.mail_dismissed', 'ok', ['job' => $id]);

        return $this->redirect('/painel/sistema', 'dispensado');
    }

    #[Route('POST', '/painel/sistema/emails/dispensar', 'panel', 'admin')]
    public function dismissAllMail(): Response
    {
        $n = $this->queue->dismiss(SendMail::type());
        $this->audit->write($this->ctx->actor(), 'system.mail_dismissed', 'ok', ['count' => $n]);

        return $this->redirect('/painel/sistema', 'dispensado');
    }

    #[Route('POST', '/painel/agentes/pausar', 'panel', 'admin')]
    public function pause(): Response
    {
        $this->emergency->pause('painel: ' . $this->ctx->user()->email . ' ' . Clock::sql());
        $this->audit->write($this->ctx->actor(), 'agents.paused');

        return $this->redirect('/painel/agentes', 'paused');
    }

    #[Route('POST', '/painel/agentes/retomar', 'panel', 'admin')]
    public function resume(): Response
    {
        $this->emergency->resume();
        $this->audit->write($this->ctx->actor(), 'agents.resumed');

        return $this->redirect('/painel/agentes', 'resumed');
    }

    /** @param array{ok: bool, texto: string, params: array<string, string|int>}|null $notice */
    private function page(?array $notice, int $status = 200): Response
    {
        $failed = [];
        foreach ($this->db->rows("SELECT public_id, type, payload, error, finished_at FROM {jobs} WHERE status = 'failed' ORDER BY finished_at DESC LIMIT 20") as $r) {
            // Para quem é e o assunto ajudam a decidir se ainda vale enviar. Só quem decide os vê.
            $mail = Data::str($r, 'type') === SendMail::type() && $this->ctx->user()->atLeast('admin') ? Json::map($r['payload'] ?? null) : null;
            $failed[] = [
                'type' => Data::str($r, 'type'), 'error' => Data::str($r, 'error'), 'when' => Data::str($r, 'finished_at'),
                'mail' => $mail === null ? null : ['id' => Data::str($r, 'public_id'), 'to' => Data::str($mail, 'to'), 'subject' => Data::str($mail, 'subject')],
            ];
        }

        $copying = $this->db->row("SELECT progress FROM {jobs} WHERE type = ? AND status IN ('queued', 'running') ORDER BY id DESC LIMIT 1", [BackupJob::type()]);

        return $this->view->page('sistema.twig', [
            'copias' => $this->backups->all(), 'copiando' => $copying === null ? null : Data::int($copying, 'progress'),
            'atualizacao' => $this->updates->status(), 'sozinhas' => $this->settings->bool('system.auto_security_updates'),
            'aviso' => $notice,
            'saude' => $this->health->checks(),
            'cron' => '*/5 * * * * ' . PhpCli::path() . ' ' . $this->paths->root . '/core/cron.php >/dev/null 2>&1',
            'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'falhas' => $failed,
            'email' => [
                'transport' => $this->settings->str('mail.transport'), 'from_address' => $this->settings->str('mail.from_address'), 'host' => $this->settings->str('mail.smtp_host'),
                'port' => $this->settings->int('mail.smtp_port'), 'user' => $this->settings->str('mail.smtp_user'), 'has_password' => $this->settings->str('mail.smtp_password') !== '',
            ],
        ], $status);
    }

    private function t(string $k): string
    {
        return $this->translator->t($k, ['site' => $this->settings->str('site.name')]);
    }

    private \AgentPress\I18n\Translator $translator;

    #[\Symfony\Contracts\Service\Attribute\Required]
    public function setTranslator(\AgentPress\I18n\Translator $t): void
    {
        $this->translator = $t;
    }
}
