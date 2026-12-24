<?php

/*
 * Roda dentro de um site instalado pelo pacote. Usa o Twig do sistema, depois o Twig 2 que um plugin levaria,
 * e o do sistema de novo, tudo no mesmo processo. Sem o prefixo, a segunda parte pararia com "class already in use".
 * Uso: php twig-antigo.php <pasta do site> <pasta com vendor/ do Twig antigo>
 */

declare(strict_types=1);

use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;

[, $site, $antigo] = $argv;
$nucleo = "$site/public/agentpress";
require "$nucleo/vendor/autoload.php";
$kernel = new Kernel(Paths::detect($nucleo, "$site/public"));
$pedido = 'AgentPressVendor\Symfony\Component\HttpFoundation\Request';
$tela = static function () use ($kernel, $pedido): string {
    $r = $kernel->handle($pedido::create('http://localhost/painel/entrar'));

    return $r->getStatusCode() . (str_contains((string) $r->getContent(), 'name="password"') ? ' com formulário' : ' sem formulário');
};
$passos = [$tela()];
require "$antigo/vendor/autoload.php";
$twig = new Twig\Environment(new Twig\Loader\ArrayLoader(['a' => '{% spaceless %}<b>{{ nome|upper }}</b> <i>x</i>{% endspaceless %}']));
$passos[] = Twig\Environment::VERSION . ' ' . $twig->render('a', ['nome' => 'aroeira']);
$passos[] = $tela();
$esperado = ['200 com formulário', '2.16.1 <b>AROEIRA</b><i>x</i>', '200 com formulário'];
echo $passos === $esperado && !class_exists('AgentPressVendor\Twig\Extension\Nada') && AgentPressVendor\Twig\Environment::VERSION !== Twig\Environment::VERSION ? 'ok' : json_encode($passos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
