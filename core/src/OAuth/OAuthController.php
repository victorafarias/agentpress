<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Kernel\Config;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\View\View;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Endereços públicos do OAuth: descoberta, autorização, troca, registro e revogação. */
final readonly class OAuthController
{
    public function __construct(private Context $ctx, private Server $server, private Clients $clients, private RateLimiter $limits, private Config $config, private View $view, private AuditLog $audit)
    {
    }

    #[Route('ANY', '/.well-known/oauth-protected-resource', 'machine')]
    #[Route('ANY', '/.well-known/oauth-protected-resource/mcp', 'machine')]
    public function resource(): Response
    {
        return $this->read($this->server->resourceMetadata(...));
    }

    #[Route('ANY', '/.well-known/oauth-authorization-server', 'machine')]
    public function metadata(): Response
    {
        return $this->read($this->server->metadata(...));
    }

    /**
     * O aplicativo manda a pessoa para cá. O cookie do painel não acompanha visita vinda de outro site,
     * então esta página só confere o pedido e abre a tela de autorização a partir do próprio site.
     */
    #[Route('GET', '/oauth/authorize', 'machine')]
    public function authorize(): Response
    {
        $this->on();
        $ip = Https::ip($this->ctx->request);
        if ($this->limits->hit('oauth-pedido', $ip, 60, 600) > 0) {
            throw new HttpError(429, 'error.too_many');
        }
        $query = Data::toMap($this->ctx->request->query->all());
        try {
            $this->server->request($query, $ip);
        } catch (RequestError $e) {
            return $e->redirect !== null ? new RedirectResponse($e->redirect, 302) : $this->page('oauth_erro.twig', ['motivo' => $e->getMessage(), 'codigo' => $e->error], $e->status);
        }

        return $this->page('oauth_seguir.twig', ['destino' => $this->config->basePath() . '/painel/autorizar?p=' . $this->server->seal($query)]);
    }

    #[Route('ANY', '/oauth/token', 'machine')]
    public function token(): Response
    {
        return $this->write('oauth-token', 60, function (): Response {
            $r = $this->ctx->request;
            $f = new Psr17Factory();
            [$status, $body, $headers] = $this->server->token((new PsrHttpFactory($f, $f, $f, $f))->createRequest($r)->withParsedBody($r->request->all()));

            return new JsonResponse($body, $status, $headers);
        });
    }

    #[Route('ANY', '/oauth/revoke', 'machine')]
    public function revoke(): Response
    {
        return $this->write('oauth-token', 60, function (): Response {
            $c = $this->ctx;
            [$id, $secret] = [$c->post('client_id'), $c->post('client_secret')];
            if ($id === '') {
                [$id, $secret] = [(string) $c->request->getUser(), (string) $c->request->getPassword()];
            }
            if ($c->post('token') === '') {
                return new JsonResponse(['error' => 'invalid_request', 'error_description' => 'Missing token.'], 400);
            }

            return $this->server->revoke($c->post('token'), $id, $secret) ? new JsonResponse((object) []) : new JsonResponse(['error' => 'invalid_client'], 401);
        });
    }

    #[Route('ANY', '/oauth/register', 'machine')]
    public function register(): Response
    {
        return $this->write('oauth-registro-tentativa', 60, function (): Response {
            $raw = $this->ctx->request->getContent();
            if (strlen($raw) > Clients::MAX_BYTES) {
                return new JsonResponse(['error' => 'invalid_client_metadata', 'error_description' => 'Up to 16 KB.'], 413);
            }
            try {
                $c = $this->clients->register(Json::map($raw), Https::ip($this->ctx->request));
            } catch (ClientError $e) {
                return new JsonResponse(['error' => $e->error, 'error_description' => $e->getMessage()], $e->status);
            }
            $this->audit->write(Actor::anonymous(), 'oauth.client_registered', 'ok', ['name' => $c['client_name']], 'oauth_client', substr(Data::str($c, 'client_id'), 4));

            return new JsonResponse($c, 201);
        });
    }

    private function on(): void
    {
        if (!$this->server->available()) {
            throw new HttpError(404, 'error.not_found');
        }
    }

    /** @param \Closure(): array<string, mixed> $data */
    private function read(\Closure $data): Response
    {
        $this->on();
        if ($this->ctx->request->isMethod('OPTIONS')) {
            return self::open(new Response('', 204));
        }
        if (!$this->ctx->request->isMethodSafe()) {
            throw new HttpError(405, 'error.method');
        }

        return self::open((new JsonResponse())->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)->setData($data()));
    }

    /** @param \Closure(): Response $fn */
    private function write(string $limit, int $perMinute, \Closure $fn): Response
    {
        $this->on();
        if ($this->ctx->request->isMethod('OPTIONS')) {
            return self::open(new Response('', 204));
        }
        if (!$this->ctx->request->isMethod('POST')) {
            throw new HttpError(405, 'error.method');
        }
        $wait = $this->limits->hit($limit, Https::ip($this->ctx->request), $perMinute, 60);

        return self::open($wait > 0 ? new JsonResponse(['error' => 'temporarily_unavailable', 'error_description' => 'Too many requests.'], 429, ['Retry-After' => (string) $wait]) : $fn());
    }

    /** Aplicativos que rodam no navegador leem estes endereços de outra origem. Nenhum deles usa cookie. */
    private static function open(Response $r): Response
    {
        $r->headers->set('Access-Control-Allow-Origin', '*');
        $r->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $r->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, MCP-Protocol-Version');

        return $r;
    }

    /** @param array<string, mixed> $vars */
    private function page(string $template, array $vars, int $status = 200): Response
    {
        $r = $this->view->page($template, $vars, $status);
        $r->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");

        return $r;
    }
}
