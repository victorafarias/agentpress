<?php

declare(strict_types=1);

/**
 * Monta a Casa Aroeira em um site de desenvolvimento já instalado, usando só as ferramentas MCP.
 * Uso, em um contêiner: AGENTPRESS_DATA=/app/var/nginx php tools/demonstracao.php
 */

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Pipeline;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Media\MediaLibrary;
use AgentPress\Queue\Queue;
use AgentPress\Users\Users;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require_once $root . '/tests/CasaAroeira.php';

$c = (new Kernel(Paths::detect($root, $root . '/public')))->container();
$owner = Kernel::service($c, Users::class)->owner() ?? exit("Instale o site antes.\n");
$scopes = array_values(array_diff(Scopes::ALL, Scopes::FORBIDDEN_WITH_CODE));
$a = Kernel::service($c, Agents::class)->create('Demonstração', $owner, Actor::user($owner->id));
[, $pid] = Kernel::service($c, Agents::class)->issue('personal', $a['id'], $scopes, '+1 hour');
$p = new Principal(Kernel::service($c, \AgentPress\Database\Db::class)->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]), $a['id'], $a['public_id'], 'Demonstração', $owner->id, $scopes, 'personal');

/** Desenho de serras em camadas: imagem de verdade, sem depender de foto de terceiros. */
$draw = static function (int $seed, int $w, int $h, array $sky, array $land): string {
    mt_srand($seed);
    $im = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; ++$y) {
        $t = $y / $h;
        imageline($im, 0, $y, $w, $y, (int) imagecolorallocate($im, (int) ($sky[0][0] + ($sky[1][0] - $sky[0][0]) * $t), (int) ($sky[0][1] + ($sky[1][1] - $sky[0][1]) * $t), (int) ($sky[0][2] + ($sky[1][2] - $sky[0][2]) * $t)));
    }
    $n = 6;
    for ($i = 0; $i < $n; ++$i) {
        $k = $i / ($n - 1);
        $col = (int) imagecolorallocate($im, (int) ($sky[1][0] + ($land[0] - $sky[1][0]) * $k), (int) ($sky[1][1] + ($land[1] - $sky[1][1]) * $k), (int) ($sky[1][2] + ($land[2] - $sky[1][2]) * $k));
        [$a1, $a2, $p1, $p2] = [mt_rand(30, 90) / 1000, mt_rand(8, 26) / 1000, mt_rand(0, 628) / 100, mt_rand(0, 628) / 100];
        $pts = [];
        for ($x = 0; $x <= $w; $x += 8) {
            $pts[] = $x;
            $pts[] = (int) ($h * (0.38 + 0.11 * $i + $a1 * sin($x / $w * 5 + $p1) + $a2 * sin($x / $w * 23 + $p2)));
        }
        array_push($pts, $w, $h, 0, $h);
        imagefilledpolygon($im, $pts, $col);
    }
    ob_start();
    imagejpeg($im, null, 88);

    return (string) ob_get_clean();
};

$media = Kernel::service($c, MediaLibrary::class);
$photos = [];
foreach ([
    'serra' => [7, 'Serra ao amanhecer, com camadas de morros até o horizonte', [[246, 214, 170], [233, 190, 160]], [38, 66, 52]],
    'vale' => [21, 'Vale coberto de neblina visto da varanda', [[196, 214, 226], [214, 220, 214]], [44, 74, 66]],
    'jardim' => [33, 'Jardim da pousada no fim da tarde', [[250, 226, 180], [226, 196, 140]], [74, 92, 48]],
    'mata' => [45, 'Mata fechada atrás dos quartos', [[206, 220, 196], [168, 190, 150]], [26, 54, 36]],
] as $k => [$seed, $alt, $sky, $land]) {
    $photos[$k] = $media->add($draw($seed, 2000, 1333, $sky, $land), "$k-casa-aroeira.jpg", $alt, '', null, Actor::system())->publicId;
}

$casa = new AgentPress\Tests\CasaAroeira(static function (string $tool, array $args) use ($c, $p): array {
    $o = Kernel::service($c, Pipeline::class)->call($tool, $args, $p) ?? exit("Ferramenta inexistente: $tool\n");
    if ($o->error) {
        exit($tool . ': ' . json_encode($o->data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
    }

    return $o->data;
});
$casa->create($photos);

// Pessoas pedem um segundo acesso: as permissões de pessoas e de código não se juntam.
$scopes = ['content:read', 'inbox:read', 'people:manage'];
$a = Kernel::service($c, Agents::class)->create('Recepção', $owner, Actor::user($owner->id));
[, $pid] = Kernel::service($c, Agents::class)->issue('personal', $a['id'], $scopes, '+1 hour');
$r = new Principal(Kernel::service($c, \AgentPress\Database\Db::class)->int('SELECT id FROM {access_tokens} WHERE public_id = ?', [$pid]), $a['id'], $a['public_id'], 'Recepção', $owner->id, $scopes, 'personal');
$casa->guests(static fn (string $tool, array $args): array => (Kernel::service($c, Pipeline::class)->call($tool, $args, $r) ?? exit("Ferramenta inexistente: $tool\n"))->data);
Kernel::service($c, Queue::class)->work(30);
echo implode("\n", array_keys($casa->entries)), "\n";
