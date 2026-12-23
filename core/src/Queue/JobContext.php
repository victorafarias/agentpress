<?php

declare(strict_types=1);

namespace AgentPress\Queue;

final readonly class JobContext
{
    /** @param \Closure(int): void $progress */
    public function __construct(public string $id, public int $attempt, public bool $lastAttempt, private \Closure $progress)
    {
    }

    /** Avisa que a tarefa está viva e renova a reserva. */
    public function progress(int $percent): void
    {
        ($this->progress)(max(0, min(100, $percent)));
    }
}
