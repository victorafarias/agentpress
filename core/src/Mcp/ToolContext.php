<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Audit\Actor;

/** Entregue a cada ferramenta. A ferramenta anota aqui o alvo, para a auditoria. */
final class ToolContext
{
    public ?string $targetKind = null;

    public ?string $targetId = null;

    public ?int $changesetId = null;

    public function __construct(public readonly Principal $principal)
    {
    }

    public function actor(): Actor
    {
        return $this->principal->actor();
    }

    public function target(string $kind, ?string $id, ?int $changesetId = null): void
    {
        $this->targetKind = $kind;
        $this->targetId = $id;
        $this->changesetId = $changesetId ?? $this->changesetId;
    }
}
