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

    /** @var array<string, Tool>|null */
    private ?array $core = null;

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
        $all = $this->core();
        foreach ($this->fromPlugins() as $t) {
            // Ferramenta de plugin nunca substitui uma do núcleo.
            $all[$t->name] ??= $t;
        }

        return $this->tools = $all;
    }

    /** @return array<string, Tool> só as do núcleo */
    public function core(): array
    {
        if ($this->core !== null) {
            return $this->core;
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

        return $this->core = $all;
    }

    /** As do núcleo são achadas sem carregar plugin nenhum: um plugin quebrado não fica no caminho de quem vai consertá-lo. */
    public function get(string $name): ?Tool
    {
        return $this->core()[$name] ?? $this->all()[$name] ?? null;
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
