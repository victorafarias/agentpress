<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Plugins\RunJob;
use AgentPress\Plugins\Trial;
use AgentPress\Queue\Queue;
use AgentPress\Support\Clock;

/** Trabalho para depois da resposta. A tarefa que lança erro é repetida até três vezes. */
final readonly class Jobs
{
    /** @internal */
    public function __construct(private Queue $queue, private string $slug, private ?Trial $trial)
    {
    }

    /** @param array<string, mixed> $data */
    public function push(string $name, array $data = [], int $delaySeconds = 0): void
    {
        if ($this->trial?->record('job', ['name' => $name, 'data' => $data]) === true) {
            return;
        }
        $this->queue->push(RunJob::type(), ['plugin' => $this->slug, 'job' => $name, 'data' => $data, 'since' => Clock::sql()], $delaySeconds > 0 ? Clock::sql('+' . $delaySeconds . ' seconds') : null);
    }
}
