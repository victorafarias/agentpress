<?php

// AgentPress: entrada única. Este arquivo fica fora do núcleo e muda raramente.
declare(strict_types=1);

if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'O AgentPress precisa do PHP 8.3 ou superior. Esta hospedagem usa ' . PHP_VERSION . '. Troque a versão no painel da hospedagem.' . "\n"
        . 'AgentPress needs PHP 8.3 or newer. This server runs ' . PHP_VERSION . '. Change the version in your hosting panel.';
    exit;
}

if (is_file(__DIR__ . '/agentpress-anterior/em-prova.json')) {
    // Acabou de entrar uma versão nova: a anterior vigia e retoma o lugar se ela falhar.
    // Com @include: outra visita pode ter concluído a troca neste instante.
    @include __DIR__ . '/agentpress-anterior/core/guard.php';
}
$raiz = dirname(__DIR__);
foreach (['agentpress', 'agentpress-anterior'] as $pasta) {
    // Durante uma atualização o núcleo é trocado por renomeação. Se cair no meio, a versão anterior atende.
    if (is_file(__DIR__ . '/' . $pasta . '/core/boot.php')) {
        $raiz = __DIR__ . '/' . $pasta;
        break;
    }
}
require $raiz . '/core/boot.php';
agentpress_boot($raiz, __DIR__);
