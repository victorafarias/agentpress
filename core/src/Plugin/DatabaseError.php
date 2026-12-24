<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

final class DatabaseError extends \RuntimeException
{
    /** @internal */
    public function __construct(string $message, public readonly bool $duplicate = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
