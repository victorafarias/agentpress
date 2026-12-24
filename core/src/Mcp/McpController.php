<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Agents\Agents;
use AgentPress\Http\Context;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\Sdk\Adapter;
use AgentPress\Security\RateLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class McpController
{
    public function __construct(
        private Context $ctx,
        private Agents $agents,
        private Pipeline $pipeline,
        private Adapter $adapter,
        private Config $config,
        private RateLimiter $limits,
        private Instructions $instructions,
    ) {
    }

    #[Route('ANY', '/mcp', 'machine')]
    public function mcp(): Response
    {
        $r = $this->ctx->request;
        if ($r->isMethod('OPTIONS')) {
            return $this->adapter->handle($r, new NoTools(), $this->host(), '');
        }
        $ip = Https::ip($r);
        $token = self::token((string) $r->headers->get('Authorization'), (string) $r->headers->get('X-AgentPress-Token'));
        if ($token === null) {
            return $this->unauthorized();
        }
        if ($this->limits->blocked('mcp_auth', $ip, 30, 60) > 0) {
            return new JsonResponse(['error' => 'too_many_attempts'], 429, ['Retry-After' => '60']);
        }
        $p = $this->agents->authenticate($token, $ip);
        if ($p === null) {
            $this->limits->hit('mcp_auth', $ip, 30, 60);

            return $this->unauthorized('invalid_token', 'The token is invalid, expired or revoked. Ask the site owner for a new one in the panel (Agentes / Agents).');
        }
        $catalog = new PipelineCatalog($this->pipeline, $p);
        $res = $this->adapter->handle($r, $catalog, $this->host(), $this->instructions->text($p));
        if ($catalog->missingScope !== null && $p->kind === 'oauth_access') {
            // Cliente OAuth pode pedir a permissão que faltou sem refazer a conexão.
            return $this->unauthorized('insufficient_scope', 'This action needs the ' . $catalog->missingScope . ' permission.', implode(' ', [...$p->scopes, $catalog->missingScope]), 403, $res);
        }

        return $res;
    }

    private function host(): string
    {
        return $this->config->host();
    }

    /** O cabeçalho próprio existe para hospedagens que removem o Authorization. */
    private static function token(string $authorization, string $own): ?string
    {
        if (preg_match('/^Bearer\s+(\S+)$/iD', $authorization, $m) === 1) {
            return $m[1];
        }

        return $own !== '' ? $own : null;
    }

    private function unauthorized(string $error = '', string $description = '', string $scope = '', int $status = 401, ?Response $body = null): Response
    {
        $parts = $error === '' ? [] : ['error="' . $error . '"', 'error_description="' . $description . '"'];
        if ($this->config->basePath() === '') {
            // Em subpasta não há OAuth: anunciar os endereços levaria o aplicativo a uma página que não existe.
            $parts[] = 'resource_metadata="' . $this->config->url() . '/.well-known/oauth-protected-resource/mcp"';
            $parts[] = 'scope="' . ($scope === '' ? implode(' ', Scopes::PROFILES['builder']) : $scope) . '"';
        }
        $v = 'Bearer' . ($parts === [] ? '' : ' ' . implode(', ', $parts));
        $r = $body ?? new JsonResponse(['error' => $error === '' ? 'authorization_required' : $error, 'message' => $description === '' ? 'Send a valid token in the Authorization header: Bearer agp_...' : $description]);
        $r->setStatusCode($status);
        $r->headers->set('WWW-Authenticate', $v);
        $r->headers->set('Access-Control-Allow-Origin', '*');
        $r->headers->set('Access-Control-Expose-Headers', 'WWW-Authenticate');

        return $r;
    }
}
