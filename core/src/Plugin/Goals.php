<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Analytics\Collector;
use AgentPress\Plugins\Trial;

/** Conta um acontecimento do plugin na medição do site, para virar meta com goal_save. */
final readonly class Goals
{
    /** @internal */
    public function __construct(private Collector $collector, private string $slug, private ?Trial $trial)
    {
    }

    public function reach(string $event, ?float $value = null): void
    {
        if (preg_match('/^[a-z0-9_-]{1,40}$/D', $event) !== 1) {
            throw new \InvalidArgumentException("goal: \"$event\" is not a valid name. Use lowercase letters, numbers, - and _");
        }
        if ($this->trial?->record('goal', ['event' => $this->slug . ':' . $event, 'value' => $value]) !== true) {
            $this->collector->serverEvent($this->slug . ':' . $event, $value);
        }
    }
}
