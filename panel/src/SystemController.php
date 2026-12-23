<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Http\Route;
use AgentPress\Kernel\Emergency;
use AgentPress\Kernel\Paths;
use AgentPress\Log\Redactor;
use AgentPress\Mail\Mailer;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\System\Health;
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
    ) {
    }

    #[Route('GET', '/painel/sistema', 'panel', 'viewer')]
    public function show(): Response
    {
        return $this->page($this->ctx->query('ok') === '' ? null : ['ok' => true, 'texto' => 'account.ok_saved', 'params' => []]);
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

    /** @param array{ok: bool, texto: string, params: array<string, string>}|null $notice */
    private function page(?array $notice, int $status = 200): Response
    {
        $failed = [];
        foreach ($this->db->rows("SELECT type, error, finished_at FROM {jobs} WHERE status = 'failed' ORDER BY finished_at DESC LIMIT 20") as $r) {
            $failed[] = ['type' => Data::str($r, 'type'), 'error' => Data::str($r, 'error'), 'when' => Data::str($r, 'finished_at')];
        }

        return $this->view->page('sistema.twig', [
            'aviso' => $notice,
            'saude' => $this->health->checks(),
            'cron' => '*/5 * * * * php ' . $this->paths->root . '/core/cron.php >/dev/null 2>&1',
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
