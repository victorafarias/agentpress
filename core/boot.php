<?php

declare(strict_types=1);

use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;

/**
 * Sobe o sistema. A página em cache é servida antes de carregar qualquer biblioteca.
 */
function agentpress_boot(string $root, string $public): void
{
    define('AGENTPRESS_START', microtime(true));
    require_once $root . '/core/src/Kernel/Paths.php';
    require_once $root . '/core/src/Site/PageCacheReader.php';
    $paths = Paths::detect($root, $public);
    $next = @file_get_contents($paths->data . '/storage/fila.txt');
    $due = is_string($next) && (int) $next <= time();
    if (AgentPress\Site\PageCacheReader::serve($paths->data, $due)) {
        if ($due) {
            // Há tarefa na fila e talvez só esta visita: a página já foi entregue, o trabalho vem depois.
            require_once $root . '/vendor/autoload.php';
            (new Kernel($paths))->workAfterCachedPage();
        }

        return;
    }
    require_once $root . '/vendor/autoload.php';
    (new Kernel($paths))->run();
}
