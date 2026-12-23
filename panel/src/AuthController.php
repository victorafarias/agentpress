<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Mail\Mailer;
use AgentPress\Security\Crypto;
use AgentPress\Security\Passwords;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Users\Sessions;
use AgentPress\Users\User;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class AuthController extends PanelController
{
    public function __construct(
        private readonly Users $users,
        private readonly Sessions $sessions,
        private readonly RateLimiter $limits,
        private readonly AuditLog $audit,
        private readonly Mailer $mailer,
        private readonly Crypto $crypto,
        private readonly Translator $t,
        private readonly Settings $settings,
    ) {
    }

    #[Route('GET', '/painel/entrar', 'panel')]
    public function form(): Response
    {
        if ($this->ctx->user !== null) {
            return $this->redirect($this->back($this->ctx->query('para')));
        }

        return $this->login('', null);
    }

    #[Route('POST', '/painel/entrar', 'panel')]
    public function submit(): Response
    {
        $email = mb_strtolower(trim($this->ctx->post('email')));
        $ip = Https::ip($this->ctx->request);
        $u = $this->users->byEmail($email);
        // Navegador que já entrou nesta conta tem contagem própria: errar a senha de fora não tranca o dono.
        $account = $u !== null && $this->ctx->request->cookies->get(self::markName($u)) === $this->mark($u) ? $email . '|conhecido' : $email;
        $wait = max($this->limits->blocked('login-conta', $account, 8, 900), $this->limits->blocked('login-origem', $ip, 30, 900));
        if ($wait > 0) {
            $this->audit->write(Actor::anonymous(), 'auth.login_blocked', 'denied');

            return $this->login($email, 'login.wait', ['n' => (int) ceil($wait / 60)], 429);
        }
        if (!$this->users->checkPassword($u, $this->ctx->post('password')) || $u === null) {
            $this->limits->hit('login-conta', $account, 8, 900);
            $this->limits->hit('login-origem', $ip, 30, 900);
            $this->audit->write(Actor::anonymous(), 'auth.login_failed', 'denied', [], 'user', $u?->publicId);

            return $this->login($email, 'login.failed', [], 401);
        }
        $r = $this->redirect($u->has2fa ? '/painel/codigo?para=' . rawurlencode($this->back($this->ctx->post('para'))) : $this->back($this->ctx->post('para')));
        $this->sessions->open('panel', $u->id, $u->has2fa ? ['pending' => true] : [], $this->ctx->request, $r, !$u->has2fa);
        if (!$u->has2fa) {
            $this->done($u, $r);
        }

        return $r;
    }

    #[Route('GET', '/painel/codigo', 'panel')]
    public function codeForm(): Response
    {
        return $this->ctx->session?->pending() === true ? $this->view->page('codigo.twig', ['erro' => null, 'para' => $this->back($this->ctx->query('para'))]) : $this->redirect('/painel');
    }

    #[Route('POST', '/painel/codigo', 'panel')]
    public function code(): Response
    {
        $s = $this->ctx->session;
        $u = $s === null ? null : $this->users->find($s->subjectId);
        if ($s === null || $u === null || !$s->pending()) {
            return $this->redirect('/painel/entrar');
        }
        $to = $this->back($this->ctx->post('para'));
        if ($this->limits->hit('2fa', (string) $u->id, 6, 600) > 0) {
            return $this->view->page('codigo.twig', ['erro' => 'code.wait', 'para' => $to], 429);
        }
        if (!$this->users->check2fa($u, $this->ctx->post('code'))) {
            $this->audit->write(Actor::anonymous(), 'auth.2fa_failed', 'denied', [], 'user', $u->publicId);

            return $this->view->page('codigo.twig', ['erro' => 'code.failed', 'para' => $to], 401);
        }
        $this->limits->clear('2fa', (string) $u->id, 600);
        $r = $this->redirect($to);
        // Identificador novo depois de autenticar: um cookie plantado antes não serve para nada.
        $this->sessions->close($s, $this->ctx->request, $r);
        $this->sessions->open('panel', $u->id, ['reauth_2fa' => Clock::now()->getTimestamp()], $this->ctx->request, $r);
        $this->done($u, $r);

        return $r;
    }

    #[Route('POST', '/painel/sair', 'panel')]
    public function logout(): Response
    {
        $r = $this->redirect('/painel/entrar');
        if ($this->ctx->session !== null) {
            $this->sessions->close($this->ctx->session, $this->ctx->request, $r);
            $this->audit->write($this->ctx->actor(), 'auth.logout');
        }

        return $r;
    }

    #[Route('GET', '/painel/confirmar', 'panel', 'viewer')]
    public function sudoForm(): Response
    {
        return $this->view->page('confirmar.twig', ['erro' => null, 'para' => $this->back($this->ctx->query('para'))]);
    }

    #[Route('POST', '/painel/confirmar', 'panel', 'viewer')]
    public function sudo(): Response
    {
        $u = $this->ctx->user();
        $to = $this->back($this->ctx->post('para'));
        if ($this->limits->hit('confirmar', (string) $u->id, 6, 600) > 0) {
            return $this->view->page('confirmar.twig', ['erro' => 'code.wait', 'para' => $to], 429);
        }
        if (!$this->users->checkPassword($u, $this->ctx->post('password')) || ($u->has2fa && !$this->users->check2fa($u, $this->ctx->post('code')))) {
            $this->audit->write($this->ctx->actor(), 'auth.confirm_failed', 'denied');

            return $this->view->page('confirmar.twig', ['erro' => $u->has2fa ? 'sudo.failed_2fa' : 'login.failed_password', 'para' => $to], 401);
        }
        $this->limits->clear('confirmar', (string) $u->id, 600);
        $s = $this->ctx->session();
        $this->sessions->save($s, ($u->has2fa ? ['reauth_2fa' => Clock::now()->getTimestamp()] : []) + $s->data, true);

        return $this->redirect($to);
    }

    #[Route('GET', '/painel/esqueci', 'panel')]
    public function forgot(): Response
    {
        return $this->view->page('esqueci.twig', ['enviado' => false, 'arquivo' => $this->users->recoverByFile()]);
    }

    #[Route('POST', '/painel/esqueci', 'panel')]
    public function sendReset(): Response
    {
        if ($this->limits->hit('esqueci', Https::ip($this->ctx->request), 5, 3600) === 0 && $this->limits->hit('esqueci-conta', mb_strtolower(trim($this->ctx->post('email'))), 3, 3600) === 0) {
            $this->users->requestReset($this->ctx->post('email'));
        }

        // A mesma resposta com ou sem conta, para não revelar quem está cadastrado.
        return $this->view->page('esqueci.twig', ['enviado' => true, 'arquivo' => false]);
    }

    #[Route('GET', '/painel/redefinir/{token}', 'panel')]
    public function resetForm(string $token): Response
    {
        $u = $this->users->userForReset($token);

        return $this->view->page('redefinir.twig', ['valido' => $u !== null, 'erro' => null, 'titulo' => 'reset.title', 'acao' => '/painel/redefinir/' . $token, 'email' => $u->email ?? ''], $u === null ? 410 : 200);
    }

    #[Route('POST', '/painel/redefinir/{token}', 'panel')]
    public function reset(string $token): Response
    {
        $u = $this->users->userForReset($token);
        if ($u === null) {
            return $this->resetForm($token);
        }
        $problem = $this->passwordProblem($u->email);
        if ($problem !== null) {
            return $this->view->page('redefinir.twig', ['valido' => true, 'erro' => $problem, 'titulo' => 'reset.title', 'acao' => '/painel/redefinir/' . $token, 'email' => $u->email], 422);
        }
        $byFile = $this->users->resetIsByFile($token);
        $this->users->reset($token, $this->ctx->post('password'));
        if ($byFile) {
            $this->users->clearRecoverFile();
            if ($u->has2fa) {
                $this->users->disable2fa($u, Actor::user($u->id));
            }
        }

        return $this->redirect('/painel/entrar', 'reset');
    }

    #[Route('GET', '/painel/convite/{token}', 'panel')]
    public function inviteForm(string $token): Response
    {
        $email = $this->users->invited($token);

        return $email === null ? $this->inviteEnded() : $this->view->page('redefinir.twig', ['valido' => true, 'erro' => null, 'titulo' => 'invite.title', 'acao' => '/painel/convite/' . $token, 'email' => $email]);
    }

    private function inviteEnded(): Response
    {
        return $this->view->page('redefinir.twig', ['valido' => false, 'erro' => null, 'titulo' => 'invite.title', 'acao' => '', 'email' => ''], 410);
    }

    #[Route('POST', '/painel/convite/{token}', 'panel')]
    public function invite(string $token): Response
    {
        $email = $this->users->invited($token);
        if ($email === null) {
            return $this->inviteEnded();
        }
        $problem = $this->passwordProblem($email);
        if ($problem !== null) {
            return $this->view->page('redefinir.twig', ['valido' => true, 'erro' => $problem, 'titulo' => 'invite.title', 'acao' => '/painel/convite/' . $token, 'email' => $email], 422);
        }
        $u = $this->users->acceptInvite($token, $this->ctx->post('password'), $this->t->locale());

        return $u === null ? $this->inviteEnded() : $this->redirect('/painel/entrar', 'invite');
    }

    private function passwordProblem(string $email): ?string
    {
        return $this->ctx->post('password') !== $this->ctx->post('password2') ? 'password.mismatch' : Passwords::problem($this->ctx->post('password'), $email);
    }

    /** @param array<string, string|int> $params */
    private function login(string $email, ?string $error, array $params = [], int $status = 200): Response
    {
        return $this->view->page('entrar.twig', ['email' => $email, 'erro' => $error, 'params' => $params, 'para' => $this->back($this->ctx->query('para') . $this->ctx->post('para')), 'ok' => $this->ctx->query('ok')], $status);
    }

    /** Depois de entrar: registra e avisa quando o navegador é novo. */
    /** Cookie que marca um navegador em que esta pessoa já entrou. Não dá acesso a nada. */
    private function mark(User $u): string
    {
        return $this->crypto->sign('navegador|' . $u->publicId, 'navegador');
    }

    private static function markName(User $u): string
    {
        return 'ap_nav_' . substr(hash('sha256', $u->publicId), 0, 8);
    }

    private function done(User $u, Response $r): void
    {
        $this->users->touchLogin($u);
        $this->limits->clear('login-conta', $u->email, 900);
        $this->limits->clear('login-conta', $u->email . '|conhecido', 900);
        $this->audit->write(Actor::user($u->id), 'auth.login', 'ok', [], 'user', $u->publicId);
        [$mark, $name] = [$this->mark($u), self::markName($u)];
        if ($this->ctx->request->cookies->get($name) !== $mark) {
            $r->headers->setCookie(Cookie::create($name, $mark, Clock::now()->modify('+1 year'), '/', null, Https::secure($this->ctx->request), true, false, Cookie::SAMESITE_STRICT));
            if ($u->lastLoginAt !== null) {
                $agent = self::browser(Data::toStr($this->ctx->request->headers->get('User-Agent')));
                $this->mailer->notify($u->email, 'mail.new_login', ['agent' => $agent, 'when' => Formatter::date(Clock::now(), $u->locale, $this->settings->str('site.timezone'), 'datetime')], $u->locale, $this->config->url() . '/painel/conta');
            }
        }
    }

    private static function browser(string $ua): string
    {
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => '?',
        };
        $o = match (true) {
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => '?',
        };

        return $b . ', ' . $o;
    }
}
