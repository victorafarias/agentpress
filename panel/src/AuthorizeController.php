<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Mcp\ForbiddenScopes;
use AgentPress\Mcp\Scopes;
use AgentPress\OAuth\Request;
use AgentPress\OAuth\RequestError;
use AgentPress\OAuth\Server;
use AgentPress\Plugins\Versions;
use Symfony\Component\HttpFoundation\Response;

/** Tela em que a pessoa decide o que um aplicativo pode fazer no site. */
final class AuthorizeController extends PanelController
{
    public function __construct(private readonly Server $server, private readonly Versions $plugins)
    {
    }

    #[Route('GET', '/painel/autorizar', 'panel', 'admin', true)]
    public function show(): Response
    {
        $r = $this->pending();

        // Código nunca vem marcado, mesmo quando o aplicativo pede. Quem pede de tudo começa sem os dados de visitantes, que não andam com o resto.
        $marked = array_values(array_diff($r->scopes, ['code:write']));

        return $this->form($r, Scopes::clash($marked) ? array_values(array_diff($marked, Scopes::VISITOR_TEXTS)) : $marked);
    }

    #[Route('POST', '/painel/autorizar', 'panel', 'admin', true)]
    public function decide(): Response
    {
        $r = $this->pending();
        $u = $this->ctx->user();
        if ($this->ctx->post('decisao') !== 'autorizar') {
            return $this->away($r, $this->server->deny($r, $this->ctx->actor()), false);
        }
        $marked = $this->ctx->postList('scopes');
        $code = in_array('code:write', $marked, true);
        try {
            $scopes = Scopes::withPlugins($marked);
            $erro = match (true) {
                $scopes === [] => 'agents.no_scopes',
                $code && !$u->has2fa => 'agents.code_needs_2fa',
                default => null,
            };
            if ($erro !== null) {
                return $this->form($r, $marked, $erro, 422);
            }
            if ($code && !$this->ctx->session()->sudo2fa()) {
                return $this->redirect('/painel/confirmar?para=' . rawurlencode($this->ctx->path . '?p=' . $this->ctx->query('p')));
            }

            return $this->away($r, $this->server->approve($r, $scopes, $u, $this->ctx->actor()), true);
        } catch (ForbiddenScopes) {
            return $this->form($r, $marked, Scopes::clash($marked) ? 'agents.forbidden' : 'agents.forbidden_agent', 422);
        }
    }

    private function pending(): Request
    {
        $q = $this->server->available() ? $this->server->unseal($this->ctx->query('p')) : null;
        if ($q === null) {
            throw new HttpError(410, 'error.authorize_expired');
        }
        try {
            return $this->server->request($q);
        } catch (RequestError) {
            throw new HttpError(410, 'error.authorize_expired');
        }
    }

    /** @param list<string> $marked */
    private function form(Request $r, array $marked, ?string $erro = null, int $status = 200): Response
    {
        $known = [...Scopes::ALL, ...array_unique([...array_filter($r->scopes, Scopes::isPlugin(...)), ...array_keys($this->plugins->toolScopes())])];

        return $this->view->page('autorizar.twig', [
            'p' => $this->ctx->query('p'), 'app' => $r->client->name, 'dominio' => $r->client->verifiedHost(), 'destino' => $r->destination(), 'local' => $r->local(),
            'pedidas' => array_values(array_intersect($known, $r->scopes)), 'outras' => array_values(array_diff($known, $r->scopes)), 'marcadas' => $marked, 'erro' => $erro,
        ], $status);
    }

    /** A política de formulários do painel só aceita envio para o próprio site: a saída é por uma página com link. */
    private function away(Request $r, string $to, bool $ok): Response
    {
        return $this->view->page('autorizado.twig', ['app' => $r->client->name, 'para' => $to, 'autorizado' => $ok]);
    }
}
