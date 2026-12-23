<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

final class ForbiddenScopes extends \DomainException
{
    public function __construct()
    {
        parent::__construct('code:write não pode ser combinada com inbox:read nem people:manage.');
    }
}
