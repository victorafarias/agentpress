<?php

declare(strict_types=1);

namespace AgentPress\Queue;

final readonly class JobContext
{
    /**
     * @param \Closure(int): void $progress
     * @param \Closure(): void|null $last
     */
    public function __construct(public string $id, public int $attempt, public bool $lastAttempt, private \Closure $progress, private ?\Closure $last = null)
    {
    }

    /** Pede que este processo não comece outra tarefa depois desta. */
    public function last(): void
    {
        if ($this->last !== null) {
            ($this->last)();
        }
    }

    /** Avisa que a tarefa está viva e renova a reserva. */
    public function progress(int $percent): void
    {
        ($this->progress)(max(0, min(100, $percent)));
    }
}
