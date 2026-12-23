<?php

declare(strict_types=1);

namespace AgentPress\Queue;

/** Lançada por uma tarefa que precisa esperar (ex.: limite de envio). Não conta como tentativa. */
final class Retry extends \RuntimeException
{
    public function __construct(public readonly int $seconds, string $why = '')
    {
        parent::__construct($why);
    }
}
