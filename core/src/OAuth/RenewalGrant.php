<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use Psr\Http\Message\ServerRequestInterface;

/** Renovação com troca a cada uso. O token é opaco e conferido no banco, não um conteúdo cifrado. */
final class RenewalGrant extends RefreshTokenGrant
{
    public function __construct(private readonly Grants $grants)
    {
        parent::__construct($grants);
        $this->setRefreshTokenTTL(new \DateInterval('P30D'));
    }

    protected function validateOldRefreshToken(ServerRequestInterface $request, string $clientId): array
    {
        $raw = $this->getRequestParameter('refresh_token', $request) ?? throw OAuthServerException::invalidRequest('refresh_token');

        return $this->grants->renew($raw, $clientId);
    }
}
