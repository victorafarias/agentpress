<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

final class ForbiddenScopes extends \DomainException
{
    public function __construct()
    {
        parent::__construct('code:write e settings:write não podem ser combinadas com inbox:read nem people:manage.');
    }
}
