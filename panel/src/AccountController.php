<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Security\Passwords;
use AgentPress\Security\RateLimiter;
use AgentPress\Security\Totp;
use AgentPress\Support\Data;
use AgentPress\Users\Sessions;
use AgentPress\Users\Users;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Symfony\Component\HttpFoundation\Response;

final class AccountController extends PanelController
{
    public function __construct(private readonly Users $users, private readonly Sessions $sessions, private readonly Translator $t, private readonly RateLimiter $limits, private readonly AuditLog $audit)
    {
    }

    #[Route('GET', '/painel/conta', 'panel', 'viewer')]
    public function show(): Response
    {
        return $this->page();
    }

    #[Route('POST', '/painel/conta/senha', 'panel', 'viewer')]
    public function password(): Response
    {
        $u = $this->ctx->user();
        if ($this->limits->hit('confirmar', (string) $u->id, 6, 600) > 0) {
            // A mesma contagem da confirmação de senha: uma sessão roubada não vira tentativa sem fim.
            return $this->page(['erro_senha' => 'code.wait'], 429);
        }
        if (!$this->users->checkPassword($u, $this->ctx->post('current'))) {
            return $this->page(['erro_senha' => 'login.failed_password'], 422);
        }
        $problem = $this->ctx->post('password') !== $this->ctx->post('password2') ? 'password.mismatch' : Passwords::problem($this->ctx->post('password'), $u->email);
        if ($problem !== null) {
            return $this->page(['erro_senha' => $problem], 422);
        }
        $this->limits->clear('confirmar', (string) $u->id, 600);
        $this->users->changePassword($u, $this->ctx->post('password'), $this->ctx->session());

        return $this->redirect('/painel/conta', 'password');
    }

    #[Route('POST', '/painel/conta/idioma', 'panel', 'viewer')]
    public function locale(): Response
    {
        $this->users->setLocale($this->ctx->user(), Translator::normalize($this->ctx->post('locale')));

        return $this->redirect('/painel/conta', 'saved');
    }

    #[Route('GET', '/painel/conta/2fa', 'panel', 'viewer', true)]
    public function twoFactor(): Response
    {
        return $this->setup(null);
    }

    #[Route('POST', '/painel/conta/2fa', 'panel', 'viewer', true)]
    public function enable(): Response
    {
        $s = $this->ctx->session();
        $codes = $this->users->enable2fa($this->ctx->user(), Data::str($s->data, 'totp_new'), $this->ctx->post('code'));
        if ($codes === null) {
            return $this->setup('code.failed');
        }
        $this->sessions->save($s, array_diff_key($s->data, ['totp_new' => 1]) + ['reauth_2fa' => time()], true);
        $this->sessions->closeAll('panel', $this->ctx->user()->id, $s);

        return $this->view->page('codigos.twig', ['codigos' => $codes]);
    }

    #[Route('POST', '/painel/conta/2fa/desligar', 'panel', 'viewer', true)]
    public function disable(): Response
    {
        $this->users->disable2fa($this->ctx->user(), $this->ctx->actor());

        return $this->redirect('/painel/conta', 'saved');
    }

    #[Route('POST', '/painel/conta/codigos', 'panel', 'viewer', true)]
    public function codes(): Response
    {
        return $this->view->page('codigos.twig', ['codigos' => $this->ctx->user()->has2fa ? $this->users->newRecoveryCodes($this->ctx->user()) : []]);
    }

    #[Route('POST', '/painel/conta/sessoes', 'panel', 'viewer')]
    public function closeOthers(): Response
    {
        $n = $this->sessions->closeAll('panel', $this->ctx->user()->id, $this->ctx->session());
        $this->audit->write($this->ctx->actor(), 'auth.sessions_closed', 'ok', ['closed_sessions' => $n], 'user', $this->ctx->user()->publicId);

        return $this->redirect('/painel/conta', 'sessions');
    }

    public static function qr(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd())))->writeString($uri);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function setup(?string $error): Response
    {
        $s = $this->ctx->session();
        $secret = Data::str($s->data, 'totp_new');
        if ($secret === '') {
            $secret = Totp::secret();
            $this->sessions->save($s, ['totp_new' => $secret] + $s->data);
        }
        $u = $this->ctx->user();

        return $this->view->page('2fa.twig', ['erro' => $error, 'segredo' => trim(chunk_split($secret, 4, ' ')), 'qr' => self::qr(Totp::uri($secret, $u->email, 'AgentPress ' . $this->config->host()))], $error === null ? 200 : 422);
    }

    /** @param array<string, mixed> $vars */
    private function page(array $vars = [], int $status = 200): Response
    {
        $u = $this->ctx->user();

        return $this->view->page('conta.twig', $vars + ['erro_senha' => null, 'ok' => $this->ctx->query('ok'), 'codigos_restantes' => $u->has2fa ? $this->users->recoveryCodesLeft($u) : 0, 'idioma' => $this->t->locale()], $status);
    }
}
