<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** Catálogo visto por um agente: a esteira com o token dele aplicado. */
final class PipelineCatalog implements Catalog
{
    /** Permissão que faltou na última chamada, para o pedido de ampliação por OAuth. */
    public ?string $missingScope = null;

    public function __construct(private readonly Pipeline $pipeline, private readonly Principal $principal)
    {
    }

    public function list(): array
    {
        return $this->pipeline->visible($this->principal);
    }

    public function call(string $name, array $arguments): ?Outcome
    {
        $o = $this->pipeline->call($name, $arguments, $this->principal);
        $this->missingScope = $o?->missingScope;

        return $o;
    }
}
