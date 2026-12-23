<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Audit\Actor;

/** Agente autenticado e o que o token dele permite. */
final readonly class Principal
{
    /** @param list<string> $scopes */
    public function __construct(
        public int $tokenId,
        public int $agentId,
        public string $agentPublicId,
        public string $agentName,
        public int $ownerId,
        public array $scopes,
        public string $kind,
    ) {
    }

    public function can(?string $scope): bool
    {
        return $scope === null || in_array($scope, $this->scopes, true);
    }

    public function actor(): Actor
    {
        return new Actor('agent', $this->agentId, $this->tokenId, $this->agentName);
    }
}
