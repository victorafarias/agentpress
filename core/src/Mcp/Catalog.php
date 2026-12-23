<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** O que o adaptador do SDK precisa saber: listar e chamar. */
interface Catalog
{
    /** @return list<Tool> */
    public function list(): array;

    /**
     * @param array<string, mixed> $arguments
     *
     * @return Outcome|null null quando a ferramenta não existe
     */
    public function call(string $name, array $arguments): ?Outcome;
}
