<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Mcp\Scopes;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Users\Users;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

/**
 * Códigos e tokens no banco. Um objeto por requisição: guarda a concessão que está sendo trocada,
 * porque a biblioteca não conhece agente nem família de tokens.
 *
 * O identificador do código é <família>_<segredo>. Assim, um código usado duas vezes aponta a família
 * que nasceu dele, e ela é revogada.
 */
final class Grants implements AccessTokenRepositoryInterface, AuthCodeRepositoryInterface, RefreshTokenRepositoryInterface, ScopeRepositoryInterface
{
    private int $agentId = 0;

    private string $family = '';

    /** @var list<string> */
    private array $scopes = [];

    private string $challenge = '';

    public function __construct(private readonly Db $db, private readonly Agents $agents, private readonly Users $users, private readonly AuditLog $audit)
    {
    }

    /** Prepara a emissão de um código para este agente. */
    public function start(int $agentId, string $challenge): void
    {
        $this->agentId = $agentId;
        $this->challenge = $challenge;
        $this->family = Ids::ulid();
    }

    // Códigos

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCode();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $client = $authCodeEntity->getClient();
        if ($this->agentId === 0 || !$client instanceof Client) {
            throw new \LogicException('Código sem agente.');
        }
        $id = $this->family . '_' . Ids::secret();
        $authCodeEntity->setIdentifier($id);
        $this->db->insert('oauth_codes', [
            'code_hash' => hash('sha256', $id, true), 'client_id' => $client->id, 'agent_id' => $this->agentId, 'user_id' => self::userId($authCodeEntity->getUserIdentifier()),
            'scopes' => Json::encode(array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $authCodeEntity->getScopes())),
            'resource' => $this->agents->resource(), 'redirect_uri' => (string) $authCodeEntity->getRedirectUri(), 'code_challenge' => $this->challenge, 'expires_at' => Clock::sql('+5 minutes'),
        ]);
    }

    public function revokeAuthCode(string $codeId): void
    {
        $this->db->update('oauth_codes', ['used_at' => Clock::sql()], ['code_hash' => hash('sha256', $codeId, true)]);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        $r = $this->db->row('SELECT * FROM {oauth_codes} WHERE code_hash = ? FOR UPDATE', [hash('sha256', $codeId, true)]);
        if ($r === null) {
            return true;
        }
        $family = explode('_', $codeId, 2)[0];
        if ($r['used_at'] !== null) {
            $this->reused($family, 'code');

            return true;
        }
        $this->agentId = Data::int($r, 'agent_id');
        $this->family = $family;
        $this->scopes = Json::strings($r['scopes']);

        return Data::str($r, 'expires_at') <= Clock::sql();
    }

    // Permissões

    public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface
    {
        return $identifier !== '' && (in_array($identifier, Scopes::ALL, true) || Scopes::isPlugin($identifier)) ? new Scope($identifier) : null;
    }

    /** O que vale é o que a pessoa concedeu e ainda pode conceder, não o que o aplicativo pede agora. */
    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array
    {
        $owner = $this->users->find(self::userId($userIdentifier));
        if ($owner === null || $owner->status !== 'active') {
            throw OAuthServerException::invalidGrant('The person who authorized this access is no longer active.');
        }
        $asked = array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $scopes);
        $final = $this->agents->allowed(array_values(array_intersect($asked, $this->scopes)), $owner);
        if ($final === []) {
            throw OAuthServerException::invalidGrant('No permission left to grant.');
        }

        return array_map(static fn (string $s): Scope => new Scope($s !== '' ? $s : 'content:read'), $final);
    }

    // Token de acesso

    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface
    {
        $t = new AccessToken();
        $t->setClient($clientEntity);
        foreach ($scopes as $s) {
            $t->addScope($s);
        }
        if ($userIdentifier !== null && $userIdentifier !== '') {
            $t->setUserIdentifier($userIdentifier);
        }

        return $t;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        if (!$accessTokenEntity instanceof AccessToken) {
            throw new \LogicException('Token de outro tipo.');
        }
        [$raw, $id] = $this->issue('oauth_access', $accessTokenEntity, '+1 hour');
        $accessTokenEntity->raw = $raw;
        $accessTokenEntity->setIdentifier($id);
        $accessTokenEntity->setExpiryDateTime(Clock::now()->modify('+1 hour'));
    }

    public function revokeAccessToken(string $tokenId): void
    {
        // renew() já desligou os tokens de acesso anteriores da família.
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        // Quem confere os tokens a cada chamada é Agents::authenticate.
        return true;
    }

    // Renovação

    public function getNewRefreshToken(): RefreshTokenEntityInterface
    {
        return new RefreshToken();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $access = $refreshTokenEntity->getAccessToken();
        if (!$refreshTokenEntity instanceof RefreshToken || !$access instanceof AccessToken) {
            throw new \LogicException('Token de outro tipo.');
        }
        [$raw, $id] = $this->issue('oauth_refresh', $access, '+30 days');
        $refreshTokenEntity->raw = $raw;
        $refreshTokenEntity->setIdentifier($id);
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        // renew() já desligou a família inteira antes de emitir o par novo.
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        return true;
    }

    /**
     * Confere e gasta um token de renovação. Apresentar um já gasto indica cópia: a família inteira cai,
     * porque não há como saber qual dos dois portadores é o legítimo.
     *
     * @return array{refresh_token_id: string, access_token_id: string, client_id: string, user_id: string, scopes: list<string>}
     */
    public function renew(#[\SensitiveParameter] string $raw, string $clientId): array
    {
        $t = $this->agents->lookup($raw);
        if ($t === null || $t['kind'] !== 'oauth_refresh') {
            throw OAuthServerException::invalidRefreshToken('Unknown token.');
        }
        $t = $this->db->row('SELECT t.*, c.client_id AS client_key, a.owner_id, a.status AS agent_status FROM {access_tokens} t JOIN {oauth_clients} c ON c.id = t.client_id JOIN {agents} a ON a.id = t.agent_id WHERE t.id = ? FOR UPDATE', [$t['id']]) ?? [];
        $family = Data::str($t, 'family_id');
        if (Data::str($t, 'client_key') !== $clientId) {
            throw OAuthServerException::invalidRefreshToken('This token belongs to another client.');
        }
        if ($t['revoked_at'] !== null) {
            $this->reused($family, 'refresh_token');
            throw OAuthServerException::invalidRefreshToken('This token was already used. The whole connection was revoked; authorize again.');
        }
        if (Data::str($t, 'expires_at') <= Clock::sql() || $t['agent_status'] !== 'active' || Data::str($t, 'resource') !== $this->agents->resource()) {
            throw OAuthServerException::invalidRefreshToken('Expired or no longer valid.');
        }
        $this->agents->revokeFamily($family);
        $this->agentId = Data::int($t, 'agent_id');
        $this->family = $family;
        $this->scopes = Json::strings($t['scopes']);

        return ['refresh_token_id' => Data::str($t, 'public_id'), 'access_token_id' => '', 'client_id' => $clientId, 'user_id' => 'u' . Data::int($t, 'owner_id'), 'scopes' => $this->scopes];
    }

    public function daily(): void
    {
        $this->db->exec('DELETE FROM {oauth_codes} WHERE expires_at < ?', [Clock::sql('-1 day')]);
        // Token de renovação gasto fica até vencer: é ele que denuncia o reuso.
        $this->db->exec("DELETE FROM {access_tokens} WHERE kind IN ('oauth_access', 'oauth_refresh') AND expires_at < ?", [Clock::sql('-1 day')]);
    }

    private function reused(string $family, string $what): void
    {
        $this->agents->revokeFamily($family);
        $this->audit->write(Actor::anonymous(), 'oauth.reuse_detected', 'denied', ['what' => $what], 'token_family', $family);
    }

    /** @return array{string, non-empty-string} */
    private function issue(string $kind, AccessToken $t, string $ttl): array
    {
        $client = $t->getClient();
        if ($this->agentId === 0 || !$client instanceof Client) {
            throw new \LogicException('Token sem agente.');
        }
        [$raw, $id] = $this->agents->issue($kind, $this->agentId, array_values(array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $t->getScopes())), $ttl, $client->id, $this->family);
        if ($id === '') {
            throw new \LogicException('Token sem identificador.');
        }

        return [$raw, $id];
    }

    private static function userId(?string $identifier): int
    {
        return (int) substr((string) $identifier, 1);
    }
}
