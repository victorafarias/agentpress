<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Kernel\Paths;
use AgentPress\System\DailyTask;

final readonly class CacheSweep implements DailyTask
{
    public function __construct(private PageCache $cache, private Paths $paths)
    {
    }

    public function daily(): void
    {
        $this->cache->sweep();
        // Folhas de estilo de versões antigas do site. A página que ainda usa uma delas a renova ao ser montada.
        foreach (glob($this->paths->media() . '/_estilo/*.css') ?: [] as $f) {
            if ((int) @filemtime($f) < time() - 30 * 86_400) {
                @unlink($f);
            }
        }
    }
}
