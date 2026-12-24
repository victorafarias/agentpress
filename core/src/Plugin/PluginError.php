<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** Erro previsto: a mensagem é mostrada a quem chamou e não conta como falha do plugin. */
final class PluginError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
