<?php

declare(strict_types=1);

/**
 * Mede o painel com 100 mil páginas vistas no mês, em um site descartável do ambiente de testes.
 * Em uma hospedagem de verdade, a mesma medida é feita por tools/sonda/medir.php.
 * Uso, no contêiner de testes: php tools/carga-indicadores.php [páginas vistas por mês]
 */

use AgentPress\Analytics\Days;
use AgentPress\Analytics\PagePaths;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Summaries;
use AgentPress\Database\Db;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\Site;

define('AGENTPRESS_MEDIDA', true);
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/sonda/medir.php';

$views = max(1000, (int) ($argv[1] ?? 100_000));
$site = Site::create();
$bad = false;
try {
    CasaAroeira::build($site);
    $days = $site->get(Days::class);
    for ($i = 0; $i < AgentPressMedida::DAYS; ++$i) {
        AgentPressMedida::fill($site->get(Db::class), $days, $site->get(PagePaths::class), $views, $i);
    }
    $today = $days->today();
    $t = microtime(true);
    foreach (Days::between(Days::add($today, 1 - AgentPressMedida::DAYS), $today) as $d) {
        $site->get(Summaries::class)->recompute($d);
    }
    printf("resumir um dia: %d ms\n", (microtime(true) - $t) * 1000 / AgentPressMedida::DAYS);
    $o = $site->get(Reports::class)->overview(Days::add($today, -29), $today);
    printf("%d páginas vistas e %d sessões em 30 dias\n", $o['pageviews'], $o['sessions']);
    $measure = new AgentPressMedida($site->paths);
    $peak = 0;
    for ($i = 0; $i < AgentPressMedida::screenCount(); ++$i) {
        $s = $measure->screen($site->paths, 'https://casa.example', $i);
        printf("%-28s mediana %4d ms, pior %4d ms, refazendo o dia %4d ms\n", $s['tela'], $s['mediana_ms'], $s['pior_ms'], $s['refazendo_o_dia_ms']);
        $bad = $bad || !$s['ok'];
        $peak = max($peak, $s['pico_mb']);
    }
    printf("memória: %.1f MB\n", $peak);
} finally {
    $site->destroy();
}
exit($bad ? 1 : 0);
