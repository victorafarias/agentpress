<?php

declare(strict_types=1);

namespace AgentPress\Database;

final class LockBusy extends \RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct('Outra operação está em andamento: ' . $name);
    }
}
