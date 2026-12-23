<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** De onde vêm as ferramentas oferecidas por plugins. */
interface PluginTools
{
    /** @return list<Tool> */
    public function mcpTools(): array;
}
