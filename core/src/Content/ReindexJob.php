<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;

final readonly class ReindexJob implements JobHandler
{
    public function __construct(private Projector $projector, private PageCache $cache)
    {
    }

    public static function type(): string
    {
        return 'content.reindex';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $n = $this->projector->reindex(Data::str($payload, 'type'), static fn (int $n) => $job->progress(min(95, intdiv($n, 100))));
        $this->cache->purge(['list:' . Data::str($payload, 'type')]);

        return ['entries' => $n];
    }
}
