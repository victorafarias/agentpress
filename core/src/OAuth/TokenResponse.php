<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Support\Clock;
use AgentPress\Support\Json;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use Psr\Http\Message\ResponseInterface;

final class TokenResponse extends BearerTokenResponse
{
    public function generateHttpResponse(ResponseInterface $response): ResponseInterface
    {
        $out = [
            'access_token' => $this->accessToken->toString(),
            'token_type' => 'Bearer',
            'expires_in' => max(0, $this->accessToken->getExpiryDateTime()->getTimestamp() - Clock::now()->getTimestamp()),
            // A pessoa pode ter concedido menos ou mais do que o aplicativo pediu.
            'scope' => implode(' ', array_map(static fn (ScopeEntityInterface $s): string => $s->getIdentifier(), $this->accessToken->getScopes())),
        ];
        if (isset($this->refreshToken) && $this->refreshToken instanceof RefreshToken) {
            $out['refresh_token'] = $this->refreshToken->raw;
        }
        $response->getBody()->write(Json::encode($out));

        return $response->withStatus(200)->withHeader('Content-Type', 'application/json')->withHeader('Pragma', 'no-cache');
    }
}
