<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

/** Entrega à biblioteca um aplicativo já conferido, sem nova consulta. */
final readonly class OneClient implements ClientRepositoryInterface
{
    public function __construct(private Client $client)
    {
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        return $clientIdentifier === $this->client->clientId ? $this->client : null;
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        return false;
    }
}
