<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

interface ToolProvider
{
    /** @return list<Tool> */
    public function tools(): array;
}
