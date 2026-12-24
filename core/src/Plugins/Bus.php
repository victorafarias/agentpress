<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Queue\Queue;
use AgentPress\Support\Clock;

/**
 * Avisa os plugins de que algo aconteceu. Só enfileira: um plugin lento ou quebrado não atrasa quem
 * enviou o formulário, e o painel pode avisar sem carregar plugins.
 */
final readonly class Bus
{
    public function __construct(private Catalog $catalog, private Queue $queue)
    {
    }

    /** @param array<string, mixed> $data */
    public function emit(string $event, array $data): void
    {
        foreach ($this->catalog->plugins() as $slug => $p) {
            if (!$p->trial) {
                $this->queue->push(RunJob::type(), ['plugin' => $slug, 'event' => $event, 'data' => $data, 'since' => Clock::sql()]);
            }
        }
    }
}
