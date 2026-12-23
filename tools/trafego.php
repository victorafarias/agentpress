<?php

declare(strict_types=1);

/**
 * Tráfego de exemplo em um site de desenvolvimento já montado por tools/demonstracao.php.
 * Publica mudanças com data no passado e simula visitas pelo mesmo caminho das reais.
 * Uso, em um contêiner: AGENTPRESS_DATA=/app/var/nginx php tools/trafego.php [dias] [visitas por dia]
 */

use AgentPress\Agents\Agents;
use AgentPress\Analytics\Days;
use AgentPress\Analytics\Reports;
use AgentPress\Analytics\Summaries;
use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Pipeline;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Support\Clock;
use AgentPress\Users\Users;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require_once $root . '/tests/Traffic.php';

$nDays = max(8, (int) ($argv[1] ?? 60));
$perDay = max(1, (int) ($argv[2] ?? 30));
$c = (new Kernel(Paths::detect($root, $root . '/public')))->container();
$db = Kernel::service($c, Db::class);
$owner = Kernel::service($c, Users::class)->owner() ?? exit("Instale o site antes.\n");
$scopes = array_values(array_diff(Scopes::ALL, Scopes::FORBIDDEN_WITH_CODE));
$a = Kernel::service($c, Agents::class)->create('Assistente da pousada', $owner, Actor::user($owner->id));
[, $pid] = Kernel::service($c, Agents::class)->issue('personal', $a['id'], $scopes, '+1 hour');
$p = new Principal($db->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]), $a['id'], $a['public_id'], 'Assistente da pousada', $owner->id, $scopes, 'personal');
$ok = static function (string $tool, array $args) use ($c, $p): array {
    $o = Kernel::service($c, Pipeline::class)->call($tool, $args, $p) ?? exit("Ferramenta inexistente: $tool\n");

    return $o->error ? exit($tool . ': ' . json_encode($o->data, JSON_UNESCAPED_UNICODE) . "\n") : $o->data;
};
$entry = static fn (string $path): string => (string) $db->value('SELECT o.public_id FROM {objects} o JOIN {entries} e ON e.object_id = o.id WHERE e.path = ?', [$path]);

// O site "nasceu" antes do período, para as mudanças seguintes terem com o que comparar.
$db->exec('UPDATE {changesets} SET published_at = ?, created_at = ? WHERE published_at IS NOT NULL', [Clock::sql('-' . ($nDays + 5) . ' days'), Clock::sql('-' . ($nDays + 5) . ' days')]);
$changes = [
    [24, 'Título novo na página A casa', 'O título antigo não dizia o que a pessoa encontra na página.', 'content_update', static fn (): array => ['entry_id' => $entry('/a-casa'), 'title' => 'A casa e a família']],
    [16, 'Meta de contato', 'Medir quantas visitas chegam à página de contato.', 'goal_save', static fn (): array => ['handle' => 'contato', 'label' => 'Viu o contato', 'kind' => 'visit', 'match' => '/contato']],
    [9, 'Resposta sobre crianças nas dúvidas', 'Pergunta frequente no telefone.', 'content_update', static fn (): array => ['entry_id' => $entry('/duvidas'), 'seo' => ['description' => 'Horários, crianças, animais e o que levar para a serra.']]],
    [4, 'Cor dos botões mais escura', 'Aumentar o contraste do texto branco sobre o botão.', 'theme_update', static fn (): array => ['color' => ['primary' => '#24503a']]],
];
foreach ($changes as [$ago, $title, $reason, $tool, $args]) {
    $cs = $ok('changeset_open', ['title' => $title, 'reason' => $reason])['changeset_id'];
    $ok($tool, ['changeset_id' => $cs] + $args());
    $ok('changeset_publish', ['changeset_id' => $cs]);
    $at = Clock::sql("-$ago days");
    $db->exec('UPDATE {changesets} SET published_at = ?, created_at = ? WHERE public_id = ?', [$at, $at, $cs]);
}
$days = Kernel::service($c, Days::class);
$today = $days->today();
$start = Days::add($today, -$nDays);
$t = new AgentPress\Tests\Traffic($c, ['/', '/quartos', '/contato', '/quartos/quarto-ipe', '/a-casa', '/como-chegar', '/duvidas', '/quartos/quarto-araucaria', '/blog/festa-do-pinhao'], '/contato', 2026);
$t->run($start, Days::add($today, -1), static function (string $d) use ($start, $perDay): int {
    $week = (int) (new DateTimeImmutable($d))->format('N');

    // Cresce devagar e enche no fim de semana.
    return (int) round($perDay * (0.75 + Days::count($start, $d) / 120) * ($week >= 5 ? 1.45 : 0.9) * mt_rand(85, 115) / 100);
});
foreach (Days::between($start, $today) as $d) {
    Kernel::service($c, Summaries::class)->recompute($d);
}
$db->exec('DELETE FROM {rate_limits}');
$r = Kernel::service($c, Reports::class)->overview($start, Days::add($today, -1));
foreach (['sessions', 'pageviews', 'new_visitors', 'goals'] as $k) {
    echo str_pad($k, 14), ' esperado ', $t->total[$k], ', medido ', $r[$k], "\n";
}
exit($t->total['sessions'] === $r['sessions'] && $t->total['pageviews'] === $r['pageviews'] ? 0 : 1);
