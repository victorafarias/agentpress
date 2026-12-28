<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\Audit\Actor;
use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Http\SameOrigin;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Security\Passwords;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Site\Addresses;
use AgentPress\Site\Document;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Users\Sessions;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada, cadastro e conta dos membros do site. Nada aqui toca as contas do painel.
 * Os envios são aceitos só de páginas deste site: o cookie do membro é SameSite e a origem é conferida.
 */
final readonly class MemberController
{
    public function __construct(
        private Context $ctx,
        private Members $members,
        private Groups $groups,
        private MemberForms $forms,
        private MemberUrls $urls,
        private Document $document,
        private Sessions $sessions,
        private RateLimiter $limits,
        private Settings $settings,
        private Config $config,
        private Translator $t,
        private Addresses $addresses,
    ) {
    }

    /** @param array<string, string|int> $params */
    private function t(string $key, array $params = []): string
    {
        return $this->t->t($key, $params, $this->settings->str('site.locale'));
    }

    private function page(string $title, string $text, string $html, int $status = 200): Response
    {
        return $this->document->system($this->t($title), $text === '' ? '' : $this->t($text), static fn (): string => $html, $this->members->viewer($this->ctx->request), $status);
    }

    private function own(): void
    {
        if (!SameOrigin::ok($this->ctx->request)) {
            throw new HttpError(403, 'error.forbidden');
        }
    }

    private function to(string $path): Response
    {
        return new RedirectResponse($this->addresses->link($path), 303, ['Cache-Control' => 'no-store']);
    }

    /** Destino depois de entrar: sempre dentro do site e nunca no painel. */
    private function target(string $to): string
    {
        $base = $this->config->basePath();
        $to = $base !== '' && str_starts_with($to, $base . '/') ? substr($to, strlen($base)) : $to;
        $ok = str_starts_with($to, '/') && HtmlCleaner::safeLink($to) && preg_match('#^/(painel|_ap|mcp|oauth)(/|$)#', $to) !== 1;
        $default = $this->settings->str('members.after_login');

        return $ok && $to !== '/' ? $to : ($default === '' ? '/' : $default);
    }

    #[Route('GET', '/_ap/membro/entrar')]
    #[Route('GET', '/_ap/member/login')]
    public function loginForm(): Response
    {
        $to = $this->ctx->query('para');

        return $this->members->current($this->ctx->request) !== null ? $this->to($this->target($to)) : $this->page('site.login', $this->ctx->query('ok') === 'senha' ? 'site.member_password_saved' : '', $this->forms->login($to));
    }

    #[Route('POST', '/_ap/membro/entrar', csrf: false)]
    #[Route('POST', '/_ap/member/login', csrf: false)]
    public function login(): Response
    {
        $this->own();
        $email = mb_strtolower(trim($this->ctx->post('email')));
        $to = $this->ctx->post('para');
        $ip = Https::ip($this->ctx->request);
        // Por conta e origem, por origem e por conta: errar a senha de fora não tranca quem é dono dela tão cedo.
        $limits = [['membro-conta-origem', $email . '|' . $ip, 8, 900], ['membro-origem', $ip, 30, 900], ['membro-conta', $email, 100, 3600]];
        $wait = max(array_map(fn (array $l): int => $this->limits->blocked(...$l), $limits));
        if ($wait > 0) {
            return $this->page('site.login', '', $this->forms->login($to, $email, $this->t('login.wait', ['n' => (int) ceil($wait / 60)])), 429);
        }
        $m = $this->members->byEmail($email);
        if (!$this->members->checkPassword($m, $this->ctx->post('password')) || $m === null || $m->status === 'suspended') {
            foreach ($limits as $l) {
                $this->limits->hit(...$l);
            }

            return $this->page('site.login', '', $this->forms->login($to, $email, $this->t('login.failed')), 401);
        }
        if ($m->status === 'pending') {
            if ($this->limits->hit('membro-verificar', (string) $m->id, 3, 3600) === 0) {
                $this->members->sendVerification($m);
            }

            return $this->page('site.member_verify_title', 'site.member_verify_pending', '', 403);
        }
        $this->limits->clear('membro-conta-origem', $email . '|' . $ip, 900);

        return $this->enter($m, $this->target($to));
    }

    private function enter(Member $m, string $to): Response
    {
        $r = $this->to($to);
        $old = $this->sessions->current('member', $this->ctx->request);
        if ($old !== null) {
            $this->sessions->close($old, $this->ctx->request, $r);
        }
        $this->sessions->open('member', $m->id, [], $this->ctx->request, $r);
        $this->members->touchLogin($m);

        return $r;
    }

    #[Route('POST', '/_ap/membro/sair', csrf: false)]
    #[Route('POST', '/_ap/member/logout', csrf: false)]
    public function logout(): Response
    {
        $this->own();
        $r = $this->to('/');
        $s = $this->sessions->current('member', $this->ctx->request);
        if ($s !== null) {
            $this->sessions->close($s, $this->ctx->request, $r);
        }

        return $r;
    }

    #[Route('GET', '/_ap/membro/cadastro')]
    #[Route('GET', '/_ap/member/register')]
    public function registerForm(): Response
    {
        $this->open();

        return $this->page('site.member_register', '', $this->forms->register('', '', []));
    }

    private function open(): void
    {
        if (!$this->settings->bool('members.registration')) {
            throw new HttpError(404, 'error.not_found');
        }
    }

    #[Route('POST', '/_ap/membro/cadastro', csrf: false)]
    #[Route('POST', '/_ap/member/register', csrf: false)]
    public function register(): Response
    {
        $this->open();
        $this->own();
        $name = Text::clean($this->ctx->post('name'), 120);
        $email = Text::email($this->ctx->post('email'));
        $problem = Passwords::problem($this->ctx->post('password'), (string) $email);
        $errors = array_filter(['name' => $name === '' ? $this->t('site.form_required') : '', 'email' => $email === null ? $this->t('site.form_email') : '', 'password' => $problem === null ? '' : $this->t($problem)], static fn (string $e): bool => $e !== '');
        if ($errors !== [] || $email === null) {
            return $this->page('site.member_register', '', $this->forms->register($name, $this->ctx->post('email'), $errors), 422);
        }
        // O total por hora protege a cota de e-mail do site e quem receberia avisos sem ter pedido nada.
        if ($this->limits->hit('membro-cadastro', Https::ip($this->ctx->request), 5, 3600) > 0 || $this->limits->hit('membro-cadastro-total', '', 200, 3600) > 0) {
            return $this->page('site.member_register', '', $this->forms->register($name, $email, ['' => $this->t('site.form_wait', ['n' => 60])]), 429);
        }
        // Armadilha preenchida é programa: recebe a mesma resposta e nada acontece. O mesmo vale para excesso de avisos ao mesmo e-mail.
        if ($this->ctx->post('_site') === '' && $this->limits->hit('membro-cadastro-conta', $email, 3, 3600) === 0) {
            $this->members->register($name, $email, $this->ctx->post('password'));
        }

        return $this->page('site.member_verify_title', 'site.member_verify_sent', '');
    }

    #[Route('GET', '/_ap/membro/confirmar/{token}')]
    #[Route('GET', '/_ap/member/verify/{token}')]
    public function verifyForm(string $token): Response
    {
        $m = $this->members->forToken('email_verify', $token);

        return $m === null ? $this->expired() : $this->page('site.member_verify_title', 'site.member_verify_password', $this->forms->verify($token, $m->email, ''));
    }

    #[Route('POST', '/_ap/membro/confirmar/{token}', csrf: false)]
    #[Route('POST', '/_ap/member/verify/{token}', csrf: false)]
    public function verify(string $token): Response
    {
        $this->own();
        $m = $this->members->forToken('email_verify', $token);
        if ($m === null) {
            return $this->expired();
        }
        $wait = $this->limits->hit('membro-confirmar', (string) $m->id, 8, 900);
        $done = $wait > 0 ? null : $this->members->verify($token, $this->ctx->post('password'));
        if ($done === null) {
            return $this->page('site.member_verify_title', 'site.member_verify_password', $this->forms->verify($token, $m->email, $wait > 0 ? $this->t('login.wait', ['n' => (int) ceil($wait / 60)]) : $this->t('login.failed_password')), $wait > 0 ? 429 : 401);
        }

        return $done->status === 'active' ? $this->enter($done, $this->target('')) : $this->to($this->urls->path('login'));
    }

    private function expired(): Response
    {
        return $this->page('site.member_link_title', 'site.member_link_expired', '<p><a class="botao" href="' . htmlspecialchars($this->urls->href('forgot')) . '">' . htmlspecialchars($this->t('site.member_send_link')) . '</a></p>', 410);
    }

    #[Route('GET', '/_ap/membro/esqueci')]
    #[Route('GET', '/_ap/member/forgot')]
    public function forgotForm(): Response
    {
        return $this->page('site.member_forgot', 'site.member_forgot_text', $this->forms->forgot());
    }

    #[Route('POST', '/_ap/membro/esqueci', csrf: false)]
    #[Route('POST', '/_ap/member/forgot', csrf: false)]
    public function forgot(): Response
    {
        $this->own();
        $email = mb_strtolower(trim($this->ctx->post('email')));
        if ($this->limits->hit('membro-esqueci', Https::ip($this->ctx->request), 5, 3600) === 0 && $this->limits->hit('membro-esqueci-conta', $email, 3, 3600) === 0) {
            $this->members->requestReset($email);
        }

        return $this->page('site.member_forgot', 'site.member_forgot_sent', '');
    }

    #[Route('GET', '/_ap/membro/senha/{token}')]
    #[Route('GET', '/_ap/member/password/{token}')]
    public function resetForm(string $token): Response
    {
        $m = $this->members->forToken('password_reset', $token);

        return $m === null ? $this->expired() : $this->page('site.member_new_password', '', $this->forms->reset($token, $m->email, ''));
    }

    #[Route('POST', '/_ap/membro/senha/{token}', csrf: false)]
    #[Route('POST', '/_ap/member/password/{token}', csrf: false)]
    public function reset(string $token): Response
    {
        $this->own();
        $m = $this->members->forToken('password_reset', $token);
        if ($m === null) {
            return $this->expired();
        }
        $problem = Passwords::problem($this->ctx->post('password'), $m->email);
        if ($problem !== null) {
            return $this->page('site.member_new_password', '', $this->forms->reset($token, $m->email, $this->t($problem)), 422);
        }

        return $this->members->reset($token, $this->ctx->post('password')) === null ? $this->expired() : $this->to($this->urls->path('login') . '?ok=senha');
    }

    #[Route('GET', '/_ap/membro/conta')]
    #[Route('GET', '/_ap/member/account')]
    public function account(): Response
    {
        $m = $this->members->current($this->ctx->request);

        return $m === null ? $this->to($this->urls->path('login')) : $this->accountPage($m, [], $this->ctx->query('ok') === 'senha' ? 'site.member_password_saved' : '');
    }

    /** @param array<string, string> $errors */
    private function accountPage(Member $m, array $errors, string $text = '', int $status = 200): Response
    {
        $date = fn (string $utc): string => Formatter::date($utc, $this->settings->str('site.locale'), $this->settings->str('site.timezone'), 'datetime');

        return $this->page('site.member_account', $text, $this->forms->account($m, $this->groups->of($m->id), $date, $errors), $status);
    }

    #[Route('POST', '/_ap/membro/conta', csrf: false)]
    #[Route('POST', '/_ap/member/account', csrf: false)]
    public function change(): Response
    {
        $this->own();
        $m = $this->members->current($this->ctx->request);
        if ($m === null) {
            return $this->to($this->urls->path('login'));
        }
        $do = $this->ctx->post('acao');
        if ($do === 'exportar') {
            return new Response(Json::encode($this->members->export($m->email), JSON_PRETTY_PRINT), 200, ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="meus-dados.json"', 'Cache-Control' => 'no-store, private']);
        }
        $field = $do === 'apagar' ? 'confirm' : 'current';
        $wait = $this->limits->hit('membro-senha', (string) $m->id, 8, 900);
        if ($wait > 0 || !$this->members->checkPassword($m, $this->ctx->post($field))) {
            return $this->accountPage($m, [$do === 'apagar' ? 'apagar' : 'current' => $wait > 0 ? $this->t('login.wait', ['n' => (int) ceil($wait / 60)]) : $this->t('login.failed_password')], '', $wait > 0 ? 429 : 401);
        }
        $this->limits->clear('membro-senha', (string) $m->id, 900);
        if ($do === 'apagar') {
            $s = $this->sessions->current('member', $this->ctx->request);
            $this->members->erase($m->email, Actor::anonymous());
            $r = $this->page('site.member_erased', 'site.member_erased_text', '');
            if ($s !== null) {
                $this->sessions->close($s, $this->ctx->request, $r);
            }

            return $r;
        }
        $problem = Passwords::problem($this->ctx->post('password'), $m->email);
        if ($problem !== null) {
            return $this->accountPage($m, ['password' => $this->t($problem)], '', 422);
        }
        $this->members->changePassword($m, $this->ctx->post('password'), $this->sessions->current('member', $this->ctx->request));

        return $this->to($this->urls->path('account') . '?ok=senha');
    }
}
