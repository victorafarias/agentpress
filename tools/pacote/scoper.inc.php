<?php

// Configuração do PHP-Scoper. As dependências ganham o prefixo AgentPressVendor\, para um plugin poder levar
// outra versão da mesma biblioteca sem conflito. O código do próprio AgentPress mantém o nome: é o contrato dos plugins.

declare(strict_types=1);

$pasta = getcwd() ?: __DIR__;
$emTexto = [
    // Estes arquivos escrevem código PHP como texto, e o Scoper só troca nomes no código de verdade.
    '~/twig/twig/src/~' => 'Twig',
    '~/symfony/dependency-injection/Dumper/~' => 'Symfony',
];

return [
    'prefix' => 'AgentPressVendor',
    'exclude-namespaces' => ['AgentPress', 'Composer', 'Symfony\Polyfill'],
    'exclude-constants' => ['/^SYMFONY_[\p{L}_]+$/'],
    'exclude-files' => [
        // Definem funções globais que faltam no PHP: prefixadas, não serviriam para nada.
        ...(glob($pasta . '/vendor/symfony/polyfill-*/{bootstrap*.php,Resources/stubs/*.php}', GLOB_BRACE) ?: []),
        // As bibliotecas chamam esta função sem dizer de onde vem, e o arquivo já evita definir duas vezes.
        $pasta . '/vendor/symfony/deprecation-contracts/function.php',
        // Os arquivos soltos do núcleo não usam bibliotecas e precisam continuar no espaço global.
        $pasta . '/core/boot.php',
        $pasta . '/core/cron.php',
        $pasta . '/core/guard.php',
        ...(glob($pasta . '/core/lang/*/*.php') ?: []),
    ],
    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
    'patchers' => [
        static function (string $arquivo, string $prefixo, string $codigo) use ($emTexto): string {
            foreach ($emTexto as $onde => $nome) {
                if (preg_match($onde, str_replace('\\', '/', $arquivo)) !== 1) {
                    continue;
                }
                $codigo = (string) preg_replace_callback(
                    '/(?<!' . $prefixo . '\\\\)(?<!' . $prefixo . '\\\\\\\\)(?<![A-Za-z0-9_])(\\\\{0,2})' . $nome . '(\\\\{1,2})(?=[A-Z])/',
                    static fn (array $m): string => $m[1] . $prefixo . $m[2] . $nome . $m[2],
                    $codigo,
                );
            }

            return $codigo;
        },
    ],
];
