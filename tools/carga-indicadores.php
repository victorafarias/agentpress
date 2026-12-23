<?php

declare(strict_types=1);

/**
 * Mede o painel com 100 mil páginas vistas no mês, em um site descartável.
 * Uso, no contêiner de testes: php tools/carga-indicadores.php [páginas vistas por mês]
 */

use AgentPress\Analytics\Days;
use AgentPress\Analytics\PagePaths;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Summaries;
use AgentPress\Database\Db;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\Site;

require dirname(__DIR__) . '/vendor/autoload.php';

$views = max(1000, (int) ($argv[1] ?? 100_000));
$site = Site::create();
try {
    CasaAroeira::build($site);
    $db = $site->get(Db::class);
    $days = $site->get(Days::class);
    $paths = [];
    foreach (['/', '/quartos', '/contato', '/a-casa', '/como-chegar', '/duvidas', '/quartos/quarto-ipe'] as $p) {
        $paths[] = $site->get(PagePaths::class)->known($p);
    }
    mt_srand(3);
    $today = $days->today();
    // 60 dias: o painel compara com o período anterior. Três páginas por sessão.
    $perDay = (int) ceil($views / 30 / 3);
    $sources = [['google', 'organic'], ['direct', 'none'], ['instagram', 'social'], ['guiadaserra.example', 'referral'], ['boletim', 'email']];
    foreach (Days::between(Days::add($today, -59), $today) as $d) {
        $start = strtotime($days->start($d) . ' UTC');
        $s = $e = $v = [];
        for ($i = 0; $i < $perDay; ++$i) {
            $id = random_bytes(16);
            $at = $start + mt_rand(0, 80_000);
            [$source, $medium] = $sources[mt_rand(0, 4)];
            array_push($s, $id, substr(hash('sha256', (string) mt_rand(1, $perDay * 30), true), 0, 16), mt_rand(0, 1), gmdate('Y-m-d H:i:s', $at), gmdate('Y-m-d H:i:s', $at + 90), $paths[mt_rand(0, 6)], $paths[0], $source, $medium, mt_rand(0, 1) === 1 ? 'mobile' : 'desktop', 'Chrome', 'Android', 3, mt_rand(0, 90_000));
            for ($k = 0; $k < 3; ++$k) {
                array_push($e, $id, gmdate('Y-m-d H:i:s', $at + $k * 30), 'pageview', $paths[mt_rand(0, 6)], 20_000);
            }
        }
        foreach (array_chunk($s, 14 * 500) as $c) {
            $db->exec('INSERT INTO {an_sessions} (id, visitor_id, is_new, started_at, last_seen_at, entry_path_id, exit_path_id, source, medium, device, browser, os, pageviews, engaged_ms) VALUES ' . implode(',', array_fill(0, intdiv(count($c), 14), '(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')), $c);
        }
        foreach (array_chunk($e, 5 * 1000) as $c) {
            $db->exec('INSERT INTO {an_events} (session_id, occurred_at, kind, path_id, engaged_ms) VALUES ' . implode(',', array_fill(0, intdiv(count($c), 5), '(?,?,?,?,?)')), $c);
        }
        foreach ($paths as $p) {
            foreach (['lcp' => 160, 'inp' => 100, 'cls' => 120, 'ttfb' => 110] as $m => $mid) {
                foreach (range(-8, 8) as $b) {
                    array_push($v, $d, $p, 'mobile', $m, $mid + $b, mt_rand(1, 20));
                }
            }
        }
        $db->exec('INSERT INTO {an_vitals_daily} (day, path_id, device, metric, bucket, samples) VALUES ' . implode(',', array_fill(0, intdiv(count($v), 6), '(?,?,?,?,?,?)')), $v);
    }
    $t = microtime(true);
    foreach (Days::between(Days::add($today, -59), $today) as $d) {
        $site->get(Summaries::class)->recompute($d);
    }
    printf("resumir um dia: %d ms\n", (microtime(true) - $t) * 1000 / 60);
    $o = $site->get(Reports::class)->overview(Days::add($today, -29), $today);
    printf("%d páginas vistas e %d sessões em 30 dias\n", $o['pageviews'], $o['sessions']);
    $b = (new Browser($site))->login();
    $bad = 0;
    foreach (['/painel' => 'Visão geral', '/painel/audiencia' => 'Audiência', '/painel/velocidade' => 'Velocidade', '/painel/conta' => 'Conta (base de comparação)'] as $path => $name) {
        $ms = [];
        for ($i = 0; $i < 12; ++$i) {
            $t = microtime(true);
            $b->get($path);
            $ms[] = (microtime(true) - $t) * 1000;
        }
        $t = microtime(true);
        $db->exec("DELETE FROM {settings} WHERE name = '_an_fresh'");
        $b->get($path);
        $cold = (microtime(true) - $t) * 1000;
        sort($ms);
        printf("%-28s mediana %4d ms, pior %4d ms, refazendo o dia %4d ms\n", $name, $ms[6], $ms[11], $cold);
        $bad += $ms[6] > 500 || $cold > 1500 ? 1 : 0;
    }
} finally {
    $site->destroy();
}
exit($bad > 0 ? 1 : 0);
