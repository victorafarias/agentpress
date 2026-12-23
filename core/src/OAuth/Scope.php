<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\Entities\ScopeEntityInterface;

final readonly class Scope implements ScopeEntityInterface
{
    /** @param non-empty-string $name */
    public function __construct(private string $name)
    {
    }

    public function getIdentifier(): string
    {
        return $this->name;
    }

    public function jsonSerialize(): string
    {
        return $this->name;
    }
}
