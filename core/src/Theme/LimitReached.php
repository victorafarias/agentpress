<?php

declare(strict_types=1);

namespace AgentPress\Theme;

final class LimitReached extends \RuntimeException
{
    public function __construct(string $what)
    {
        parent::__construct('limit reached: ' . $what);
    }
}
