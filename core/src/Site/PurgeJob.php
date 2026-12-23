<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Support\Data;

/** Repete a limpeza do cache feita na publicação, para o caso de o processo ter caído logo depois dela. */
final readonly class PurgeJob implements JobHandler
{
    public function __construct(private PageCache $cache)
    {
    }

    public static function type(): string
    {
        return 'cache.purge';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        return ['pages' => $this->cache->purge(Data::strings($payload, 'tags'))];
    }
}
