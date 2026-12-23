<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\Entities\ClientEntityInterface;

/** Aplicativo que pede acesso em nome de uma pessoa. */
final readonly class Client implements ClientEntityInterface
{
    /**
     * @param non-empty-string $clientId
     * @param list<string> $redirectUris
     */
    public function __construct(
        public int $id,
        public string $clientId,
        public string $name,
        public array $redirectUris,
        /** metadata_document, dynamic ou manual */
        public string $registration,
        public ?string $secretHash,
    ) {
    }

    public function getIdentifier(): string
    {
        return $this->clientId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRedirectUri(): array
    {
        return $this->redirectUris;
    }

    public function isConfidential(): bool
    {
        return $this->secretHash !== null;
    }

    /** Domínio que responde pelo aplicativo. Só existe quando ele se identifica por endereço próprio. */
    public function verifiedHost(): ?string
    {
        return $this->registration === 'metadata_document' ? (string) parse_url($this->clientId, PHP_URL_HOST) : null;
    }
}
