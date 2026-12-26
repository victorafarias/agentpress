<?php

/*
 * Faz, a partir de um pacote pronto, outro com a versão mudada. Serve aos ensaios de atualização: montar tudo de novo
 * para cada caso levaria minutos. O resultado nunca é publicado.
 *
 * Uso: php tools/pacote/variante.php <pacote.zip> <saida.zip> <versão> <release.json> [arquivo-no-pacote=arquivo-local ...]
 */

declare(strict_types=1);

[, $de, $para, $versao, $publicacao] = $argv;
copy($de, $para) || exit("Não copiou $de\n");
$z = new ZipArchive();
$z->open($para) === true || exit("Não abriu $para\n");
$versaoPhp = 'agentpress/core/src/Kernel/Version.php';
$z->addFromString($versaoPhp, (string) preg_replace(["/(CURRENT = ')[^']+/", "/(BUILD = ')[^']+/"], ['${1}' . $versao, '${1}' . substr(hash('sha256', implode("\0", $argv)), 0, 12)], (string) $z->getFromName($versaoPhp)));
$z->addFromString('agentpress/core/release.json', (string) file_get_contents($publicacao));
foreach (array_slice($argv, 5) as $par) {
    [$nome, $arquivo] = explode('=', $par, 2);
    // Com "+", o texto entra no começo do arquivo que já existe, depois do namespace.
    if (str_starts_with($nome, '+')) {
        $nome = substr($nome, 1);
        $atual = (string) $z->getFromName($nome);
        $onde = preg_match('/^namespace /m', $atual) === 1 ? 'namespace [^;]+;' : 'declare\(strict_types=1\);';
        $texto = (string) preg_replace("/^($onde)$/m", "$1\n" . file_get_contents($arquivo), $atual, 1);
    } else {
        $texto = (string) file_get_contents($arquivo);
    }
    $z->addFromString($nome, $texto);
}
$z->close() || exit("Não gravou $para\n");
