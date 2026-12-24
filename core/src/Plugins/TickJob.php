<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Queue;
use AgentPress\Support\Clock;

/** Tarefas periódicas dos plugins. Existe só enquanto algum plugin tiver uma. */
final readonly class TickJob implements JobHandler
{
    public function __construct(private Host $host, private Queue $queue)
    {
    }

    public static function type(): string
    {
        return 'plugin.tick';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $n = $this->host->tick();
        if ($n !== null) {
            $this->queue->push(self::type(), [], Clock::sql('+10 minutes'));
        }

        return ['schedules' => $n ?? 0];
    }
}
