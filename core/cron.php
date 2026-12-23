<?php

// Gatilho principal da fila. No painel da hospedagem, agende a cada 5 minutos:
//   php /caminho/agentpress/core/cron.php
declare(strict_types=1);

use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cgi-fcgi') {
    exit;
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$public = is_dir($root . '/public') ? $root . '/public' : dirname($root);
$kernel = new Kernel(Paths::detect($root, $public));
$c = $kernel->container();
Kernel::service($c, Settings::class)->setInternal('cron_last', Clock::sql());
$n = Kernel::service($c, Queue::class)->work(240, 500);
echo $n . "\n";
