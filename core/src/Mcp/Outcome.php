<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** Resultado de uma chamada, já no formato que sai para o agente. */
final readonly class Outcome
{
    /** @param array<string, mixed> $data */
    public function __construct(public array $data, public bool $error = false, public ?string $missingScope = null)
    {
    }
}
