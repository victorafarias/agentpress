<?php

declare(strict_types=1);

namespace AgentPress\Backup;

/** Motivo pelo qual a cópia não pode ser usada. O texto está em install.restore.error.<motivo>. */
final class RestoreError extends \RuntimeException
{
    /** @param array<string, string> $params */
    public function __construct(public readonly string $why, public readonly array $params = [])
    {
        parent::__construct($why . ($params === [] ? '' : ' ' . implode(', ', $params)));
    }
}
