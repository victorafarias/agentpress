<?php

// Gera o guia plugin-api nos dois idiomas e a cópia do contrato da versão atual, em docs/contratos.
// Uma cópia publicada nunca é regravada com uma quebra: o que some ou muda pede outro primeiro número da versão.
// Uso: php tools/gerar-api.php

declare(strict_types=1);

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Version;
use AgentPress\Plugins\Contract;
use AgentPress\Plugins\Reference;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$new = json_encode(Contract::describe(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
$file = $root . '/docs/contratos/plugin-api-' . Version::PLUGIN_API . '.json';
if (is_file($file) && file_get_contents($file) !== $new) {
    $breaks = Contract::breaks(json_decode((string) file_get_contents($file), true), json_decode($new, true));
    echo 'O contrato da versão ' . Version::PLUGIN_API . " mudou.\n";
    echo $breaks === [] ? "Só há acréscimos: aumente o segundo número de Version::PLUGIN_API.\n" : "Isto quebra plugins existentes:\n- " . implode("\n- ", $breaks) . "\nDesfaça, ou aumente o primeiro número de Version::PLUGIN_API.\n";
    exit(1);
}
file_put_contents($file, $new);
$r = new Reference(new Translator($root . '/core/lang'));
foreach (['en', 'pt-BR'] as $l) {
    file_put_contents("$root/docs/manual/$l/agentes/plugin-api.md", $r->markdown($l));
}
echo "Guias e contrato em dia.\n";
