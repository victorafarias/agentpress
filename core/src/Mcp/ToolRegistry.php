<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/** Junta as ferramentas do núcleo e, por último, as dos plugins. */
final class ToolRegistry
{
    /** @var array<string, Tool>|null */
    private ?array $tools = null;

    /** @param list<class-string<ToolProvider>> $providers */
    public function __construct(private readonly ContainerInterface $container, private readonly LoggerInterface $log, private readonly array $providers)
    {
    }

    /** @return array<string, Tool> */
    public function all(): array
    {
        if ($this->tools !== null) {
            return $this->tools;
        }
        $all = [];
        foreach ($this->providers as $class) {
            $p = $this->container->get($class);
            if ($p instanceof ToolProvider) {
                foreach ($p->tools() as $t) {
                    $all[$t->name] = $t;
                }
            }
        }
        // Ordem fixa: ajuda o cache de contexto do cliente.
        ksort($all);
        foreach ($this->fromPlugins() as $t) {
            // Ferramenta de plugin nunca substitui uma do núcleo.
            $all[$t->name] ??= $t;
        }

        return $this->tools = $all;
    }

    public function get(string $name): ?Tool
    {
        return $this->all()[$name] ?? null;
    }

    /** @return list<Tool> */
    private function fromPlugins(): array
    {
        try {
            $host = $this->container->has(PluginTools::class) ? $this->container->get(PluginTools::class) : null;

            return $host instanceof PluginTools ? $host->mcpTools() : [];
        } catch (\Throwable $e) {
            $this->log->error('Ferramentas de plugins indisponíveis', ['exception' => $e]);
        }

        return [];
    }
}
