<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

final class NoTools implements Catalog
{
    public function list(): array
    {
        return [];
    }

    public function call(string $name, array $arguments): ?Outcome
    {
        return null;
    }
}
