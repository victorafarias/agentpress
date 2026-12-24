<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\ForbiddenScopes;
use AgentPress\Mcp\Scopes;
use AgentPress\Security\Crypto;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Users\User;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Servidor de autorização do site: um aplicativo recebe acesso de agente sem ninguém copiar token.
 * A biblioteca cuida do protocolo; aqui ficam as regras do AgentPress.
 */
final readonly class Server
{
    /** O que um aplicativo pede quando não diz nada: montar o site, sem código, mensagens nem pessoas. */
    public const DEFAULT_PROFILE = 'builder';

    /** Parâmetros do pedido que importam. O resto é descartado antes de atravessar o login. */
    private const PARAMS = ['response_type', 'client_id', 'redirect_uri', 'scope', 'state', 'code_challenge', 'code_challenge_method', 'resource'];

    public function __construct(private Clients $clients, private Grants $grants, private Agents $agents, private Db $db, private Crypto $crypto, private Config $config, private Settings $settings, private AuditLog $audit)
    {
    }

    /** Os endereços de descoberta ficam na raiz do domínio, então em subpasta só existe token. */
    public function available(): bool
    {
        return $this->config->basePath() === '';
    }

    /** @return array<string, mixed> */
    public function resourceMetadata(): array
    {
        return [
            'resource' => $this->agents->resource(),
            'authorization_servers' => [$this->config->url()],
            'scopes_supported' => Scopes::PROFILES[self::DEFAULT_PROFILE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => $this->settings->str('site.name'),
        ];
    }

    /** @return array<string, mixed> */
    public function metadata(): array
    {
        $u = $this->config->url();

        return [
            'issuer' => $u,
            'authorization_endpoint' => $u . '/oauth/authorize',
            'token_endpoint' => $u . '/oauth/token',
            'registration_endpoint' => $u . '/oauth/register',
            'revocation_endpoint' => $u . '/oauth/revoke',
            'scopes_supported' => Scopes::PROFILES[self::DEFAULT_PROFILE],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
            'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    /**
     * Confere o pedido de autorização.
     *
     * @param array<string, mixed> $query
     *
     * @throws RequestError
     */
    public function request(array $query, ?string $discoverFrom = null): Request
    {
        $q = [];
        foreach (self::PARAMS as $p) {
            $v = $query[$p] ?? '';
            if (!is_string($v)) {
                throw new RequestError('invalid_request', "The parameter $p must appear once.");
            }
            if ($v !== '') {
                $q[$p] = $v;
            }
        }
        $clientId = $q['client_id'] ?? '';
        if ($discoverFrom !== null) {
            try {
                $this->clients->discover($clientId, $discoverFrom);
            } catch (ClientError $e) {
                throw new RequestError($e->error, $e->getMessage(), null, $e->status);
            }
        }
        $client = $clientId === '' ? null : $this->clients->getClientEntity($clientId);
        if (!$client instanceof Client) {
            throw new RequestError('invalid_client', 'Unknown client_id. Register at /oauth/register or use the URL of a client metadata document.');
        }
        $uri = $q['redirect_uri'] ?? '';
        if ($uri === '' || !Clients::redirectAllowed($uri, $client)) {
            // Sem destino confiável, o erro não pode sair do site.
            throw new RequestError('invalid_request', 'redirect_uri is missing or was not registered by this client.');
        }
        $state = $q['state'] ?? '';
        $fail = fn (string $error, string $why): RequestError => new RequestError($error, $why, $this->callback($uri, ['error' => $error, 'error_description' => $why, 'state' => $state]));
        if (($q['response_type'] ?? '') !== 'code') {
            throw $fail('unsupported_response_type', 'Only response_type=code is supported.');
        }
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $q['code_challenge'] ?? '') !== 1 || ($q['code_challenge_method'] ?? '') !== 'S256') {
            throw $fail('invalid_request', 'PKCE is required: send code_challenge with code_challenge_method=S256.');
        }
        if (isset($q['resource']) && !$this->ours($q['resource'])) {
            throw $fail('invalid_target', 'This server only grants access to ' . $this->agents->resource() . '.');
        }
        // Permissão desconhecida é ignorada, como a RFC 6749 permite: alguns aplicativos pedem "offline_access".
        $scopes = array_values(array_filter(preg_split('/\s+/', $q['scope'] ?? '') ?: [], fn (string $s): bool => $this->grants->getScopeEntityByIdentifier($s) !== null));
        $q['scope'] = implode(' ', $scopes === [] ? Scopes::PROFILES[self::DEFAULT_PROFILE] : $scopes);
        // A porta muda a cada uso em aplicativos locais; quem decidiu se o endereço vale foi redirectAllowed().
        $known = new Client($client->id, $client->clientId, $client->name, [$uri], $client->registration, $client->secretHash);
        try {
            $inner = $this->library($known)->validateAuthorizationRequest((new ServerRequest('GET', '/oauth/authorize'))->withQueryParams($q));
        } catch (OAuthServerException $e) {
            throw $fail($e->getErrorType(), $e->getMessage());
        }

        return new Request($inner, $client, $uri, $state, $q['code_challenge'], array_values(array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $inner->getScopes())));
    }

    /**
     * O pedido viaja cifrado na URL enquanto a pessoa faz login: nada fica no banco antes de ela decidir.
     *
     * @param array<array-key, mixed> $query
     */
    public function seal(array $query): string
    {
        $keep = array_filter(array_intersect_key($query, array_flip(self::PARAMS)), is_string(...));

        return rtrim(strtr(base64_encode($this->crypto->encrypt(Json::encode(['q' => (object) $keep, 'ate' => Clock::now()->getTimestamp() + 3600]), 'oauth-pedido')), '+/', '-_'), '=');
    }

    /** @return array<string, mixed>|null */
    public function unseal(string $sealed): ?array
    {
        $d = Json::map($this->crypto->decrypt((string) base64_decode(strtr($sealed, '-_', '+/'), true), 'oauth-pedido') ?? '');

        return Data::int($d, 'ate') > Clock::now()->getTimestamp() ? Data::map($d, 'q') : null;
    }

    /**
     * A pessoa aprovou. Devolve o endereço do aplicativo com o código.
     *
     * @param list<string> $scopes o que ela marcou, que pode ser menos ou mais do que foi pedido
     *
     * @throws ForbiddenScopes
     */
    public function approve(Request $r, array $scopes, User $owner, Actor $by): string
    {
        $scopes = $this->agents->allowed($scopes, $owner);
        if ($scopes === []) {
            throw new \LogicException('Aprovação sem permissões.');
        }

        return $this->db->tx(function () use ($r, $scopes, $owner, $by): string {
            $agent = $this->db->row("SELECT a.id, a.public_id FROM {agents} a WHERE a.owner_id = ? AND a.status = 'active' AND (EXISTS (SELECT 1 FROM {access_tokens} t WHERE t.agent_id = a.id AND t.client_id = ?) OR EXISTS (SELECT 1 FROM {oauth_codes} c WHERE c.agent_id = a.id AND c.client_id = ?)) ORDER BY a.id DESC LIMIT 1", [$owner->id, $r->client->id, $r->client->id]);
            $new = $agent === null;
            $agent ??= $this->agents->create($r->client->name, $owner, $by);
            $id = Data::int($agent, 'id');
            $this->agents->compatible($id, $scopes);
            $this->clients->used($r->client->id);
            $this->grants->start($id, $r->challenge);
            $r->inner->setUser(new Person($owner->id));
            $r->inner->setScopes(array_map(static fn (string $s): Scope => new Scope($s !== '' ? $s : 'content:read'), $scopes));
            $r->inner->setAuthorizationApproved(true);
            $to = $this->library($r->client)->completeAuthorizationRequest($r->inner, new Response())->getHeaderLine('Location');
            $this->audit->write($by, 'oauth.approved', 'ok', ['client' => $r->client->clientId, 'scopes' => $scopes], 'agent', Data::str($agent, 'public_id'));
            if ($new || in_array('code:write', $scopes, true)) {
                $this->agents->announce($id, $scopes, $owner);
            }

            return $to . (str_contains($to, '?') ? '&' : '?') . 'iss=' . rawurlencode($this->config->url());
        });
    }

    public function deny(Request $r, Actor $by): string
    {
        $this->audit->write($by, 'oauth.denied', 'denied', ['client' => $r->client->clientId]);

        return $this->callback($r->redirectUri, ['error' => 'access_denied', 'error_description' => 'The person did not authorize this connection.', 'state' => $r->state]);
    }

    /**
     * Troca de código ou renovação.
     *
     * @return array{int, array<string, mixed>, array<string, string>} situação, corpo e cabeçalhos
     */
    public function token(ServerRequestInterface $request): array
    {
        $body = (array) $request->getParsedBody();
        $resource = $body['resource'] ?? null;
        if ($resource !== null && (!is_string($resource) || !$this->ours($resource))) {
            return [400, ['error' => 'invalid_target', 'error_description' => 'This server only issues tokens for ' . $this->agents->resource() . '.'], []];
        }
        // A recusa por reuso precisa gravar a revogação: por isso o erro sai da transação como valor.
        $r = $this->db->tx(function () use ($request): array|OAuthServerException {
            try {
                $res = $this->library()->respondToAccessTokenRequest($request, new Response());

                return Json::map((string) $res->getBody());
            } catch (OAuthServerException $e) {
                return $e;
            }
        });
        if ($r instanceof OAuthServerException) {
            $h = [];
            foreach ($r->getHttpHeaders() as $k => $v) {
                $h[(string) $k] = is_string($v) ? $v : '';
            }
            unset($h['Content-type']);

            return [$r->getHttpStatusCode(), ['error' => $r->getErrorType(), 'error_description' => trim($r->getMessage() . ' ' . $r->getHint())], $h];
        }

        return [200, $r, []];
    }

    /** RFC 7009: responde igual para token desconhecido, e derruba a conexão inteira do token conhecido. */
    public function revoke(string $token, string $clientId, string $secret): bool
    {
        if (!$this->clients->validateClient($clientId, $secret, null)) {
            return false;
        }
        $t = $this->agents->lookup($token);
        $c = $this->clients->getClientEntity($clientId);
        if ($t !== null && $c instanceof Client && Data::int($t, 'client_id') === $c->id && $t['family_id'] !== null) {
            $this->agents->revokeFamily(Data::str($t, 'family_id'));
            $this->audit->write(Actor::anonymous(), 'oauth.revoked', 'ok', ['client' => $clientId], 'token', Data::str($t, 'public_id'));
        }

        return true;
    }

    /** @param array<string, string> $params */
    private function callback(string $uri, array $params): string
    {
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query(array_filter($params, static fn (string $v): bool => $v !== '') + ['iss' => $this->config->url()], '', '&', PHP_QUERY_RFC3986);
    }

    /** Aceita variação de maiúsculas no domínio, barra no fim e o endereço do site sem /mcp. */
    private function ours(string $resource): bool
    {
        $n = static fn (string $u): string => rtrim((string) preg_replace_callback('#^https?://[^/]+#i', static fn (array $m): string => strtolower($m[0]), $u), '/');

        return in_array($n($resource), [$n($this->agents->resource()), $n($this->config->url())], true);
    }

    private function library(?Client $as = null): AuthorizationServer
    {
        $clients = $as === null ? $this->clients : new OneClient($as);
        $s = new AuthorizationServer($clients, $this->grants, $this->grants, new NoKey(), '-', new TokenResponse());
        $s->enableGrantType(new CodeGrant($this->grants, $this->crypto), new \DateInterval('PT1H'));
        $s->enableGrantType(new RenewalGrant($this->grants), new \DateInterval('PT1H'));

        return $s;
    }
}
