<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Http\Context;
use AgentPress\Http\Csrf;
use AgentPress\Http\Headers;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Users\Sessions;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Porteiro do painel: origem da requisição, sessão, papel, token de formulário e confirmação de senha. */
final readonly class Guard
{
    public function __construct(private Context $ctx, private Sessions $sessions, private Users $users, private Csrf $csrf, private Config $config, private Translator $t)
    {
    }

    public function check(Route $route): ?Response
    {
        if (!Headers::panelRequestAllowed($this->ctx->request)) {
            throw new HttpError(403, 'error.panel_embed');
        }
        $s = $this->sessions->current('panel', $this->ctx->request);
        $u = $s === null ? null : $this->users->find($s->subjectId);
        if ($u !== null && $u->status === 'active') {
            $this->ctx->session = $s;
            if ($s !== null && !$s->pending()) {
                $this->ctx->user = $u;
                $this->t->setLocale($u->locale);
            }
        }
        if (!$this->ctx->request->isMethodSafe() && $route->csrf) {
            $this->csrf->check();
        }
        if ($route->role === '') {
            return null;
        }
        if ($this->ctx->user === null) {
            return $this->to('/painel/entrar', $this->here());
        }
        if (!$this->ctx->user->atLeast($route->role)) {
            throw new HttpError(403, 'error.forbidden');
        }
        if ($route->sudo && !$this->ctx->session()->sudo()) {
            // Depois de confirmar, a pessoa volta para a tela e repete a ação com a senha já conferida.
            $back = $this->ctx->request->isMethodSafe() || $this->ctx->query('p') !== '' ? $this->here() : (string) parse_url((string) $this->ctx->request->headers->get('Referer'), PHP_URL_PATH);

            return $this->to('/painel/confirmar', $back);
        }

        return null;
    }

    /** O pedido de autorização de um aplicativo (p) precisa sobreviver ao login. */
    private function here(): string
    {
        return $this->ctx->path . ($this->ctx->query('p') === '' ? '' : '?p=' . $this->ctx->query('p'));
    }

    private function to(string $path, string $back): Response
    {
        return new RedirectResponse($this->config->basePath() . $path . '?para=' . rawurlencode($back), 303);
    }
}
