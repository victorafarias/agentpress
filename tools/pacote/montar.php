<?php

/*
 * Monta o pacote de instalação e de atualização: build/agentpress-<versão>.zip.
 *
 * Uso: php tools/pacote/montar.php [--versao 0.9.0] [--destino build]
 * Precisa de: public/assets compilado (npm run build) e build/scoper instalado (composer install em tools/pacote).
 *
 * O resultado é reproduzível: o mesmo código gera o mesmo arquivo, byte a byte. É assim que o responsável
 * confere, na própria máquina, que o pacote da integração contínua saiu mesmo deste código antes de assinar.
 */

declare(strict_types=1);

$raiz = strtr(dirname(__DIR__, 2), '\\', '/');
$opcoes = getopt('', ['versao:', 'destino:']);
$destino = $raiz . '/' . trim((string) ($opcoes['destino'] ?? 'build'), '/');
$trabalho = sys_get_temp_dir() . '/agentpress-pacote-' . bin2hex(random_bytes(4));

function parar(string $texto): never
{
    fwrite(STDERR, $texto . "\n");
    exit(1);
}

function rodar(string $comando, string $onde): void
{
    $p = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $canos, $onde);
    $saida = $p === false ? '' : (string) stream_get_contents($canos[1]);
    if ($p === false || proc_close($p) !== 0) {
        parar("Falhou: $comando\n$saida");
    }
}

/** @return list<string> caminhos relativos, em ordem */
function arquivos(string $pasta): array
{
    $lista = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS)) as $f) {
        $lista[] = substr(strtr($f->getPathname(), '\\', '/'), strlen($pasta) + 1);
    }
    sort($lista, SORT_STRING);

    return $lista;
}

/** @param Closure(string): bool|null $serve */
function copiar(string $de, string $para, ?Closure $serve = null): void
{
    if (is_file($de)) {
        is_dir(dirname($para)) || mkdir(dirname($para), 0o755, true);
        copy($de, $para) || parar("Não copiou $de");

        return;
    }
    foreach (arquivos($de) as $f) {
        if ($serve === null || $serve($f)) {
            copiar("$de/$f", "$para/$f");
        }
    }
}

// Versão: a do código, ou a informada (para ensaiar atualizações).
$fonte = (string) file_get_contents("$raiz/core/src/Kernel/Version.php");
$versao = (string) ($opcoes['versao'] ?? (preg_match("/CURRENT = '([^']+)'/", $fonte, $m) === 1 ? $m[1] : ''));
if (preg_match('/^\d+\.\d+\.\d+(-(alfa|beta|rc)\.\d+)?$/D', $versao) !== 1) {
    parar("Versão inválida: $versao");
}
if (!is_file("$raiz/public/assets/painel.css")) {
    parar('Falta compilar a interface: npm run build');
}
$scoper = "$raiz/build/scoper/bin/php-scoper";
if (!is_file($scoper)) {
    parar('Falta o PHP-Scoper: composer install em tools/pacote');
}

echo "AgentPress $versao\n1/5 código e dependências\n";
$bruto = "$trabalho/bruto";
foreach (['core', 'panel/src', 'panel/templates', 'installer', 'themes/base/components', 'themes/base/starters', 'themes/base/templates', 'docs/manual', 'composer.json', 'composer.lock', 'LICENSE'] as $item) {
    copiar("$raiz/$item", "$bruto/$item", static fn (string $f): bool => !str_starts_with($f, 'Container_'));
}
file_put_contents("$bruto/core/src/Kernel/Version.php", (string) preg_replace("/(CURRENT = ')[^']+/", '${1}' . $versao, $fonte));
rodar('composer install --no-dev --no-interaction --no-progress --no-scripts --classmap-authoritative', $bruto);
foreach (arquivos("$bruto/vendor") as $f) {
    // Testes e documentação das bibliotecas não vão. As licenças vão: é obrigação de quem redistribui.
    $licenca = preg_match('#/(LICENSE|COPYING|NOTICE)[^/]*$#i', $f) === 1;
    if (!$licenca && (str_starts_with($f, 'bin/') || preg_match('#^[^/]+/[^/]+/(tests?|docs?|examples?|\.github)/#i', $f) === 1 || preg_match('#\.(md|rst|neon|dist|yml|yaml|xml|lock)$#i', $f) === 1 || str_contains($f, '/.'))) {
        unlink("$bruto/vendor/$f");
    }
}

// Um pacote com o mesmo número e outro conteúdo também precisa rodar as migrações dele no primeiro acesso (Version::stamp).
$resumo = hash_init('sha256');
foreach (["$bruto", "$raiz/public/assets"] as $pasta) {
    foreach (arquivos($pasta) as $f) {
        hash_update($resumo, $f . "\0" . hash_file('sha256', "$pasta/$f") . "\n");
    }
}
$conteudo = (string) file_get_contents("$bruto/core/src/Kernel/Version.php");
$resumo = substr(hash_final($resumo), 0, 12);
$marcado = str_replace("BUILD = ''", "BUILD = '$resumo'", $conteudo, $trocas);
$trocas === 1 || parar('Não achou onde gravar o resumo do pacote em Version.php');
file_put_contents("$bruto/core/src/Kernel/Version.php", $marcado);

echo "2/5 contêiner compilado\n";
file_put_contents("$trabalho/conteiner.php", '<?php
require $argv[1] . "/vendor/autoload.php";
$p = new AgentPress\Kernel\Paths($argv[1], $argv[1], $argv[1]);
$c = "Container_" . AgentPress\Kernel\ContainerFactory::fingerprint($p);
AgentPress\Kernel\ContainerFactory::dump($argv[1], $c, $argv[1] . "/core/$c.php");
');
rodar(PHP_BINARY . ' ' . escapeshellarg("$trabalho/conteiner.php") . ' ' . escapeshellarg($bruto), $bruto);

echo "3/5 prefixo nas dependências\n";
$nucleo = "$trabalho/pacote/agentpress";
rodar(PHP_BINARY . ' -d memory_limit=2G ' . escapeshellarg($scoper) . ' add-prefix --no-interaction --force --config=' . escapeshellarg("$raiz/tools/pacote/scoper.inc.php") . ' --output-dir=' . escapeshellarg($nucleo), $bruto);
// O carregador escolhe a classe pelo mapa: ele é refeito com os nomes novos.
rodar('composer dump-autoload --no-dev --no-interaction --no-scripts --classmap-authoritative', $nucleo);
foreach (['autoload_files', 'autoload_static'] as $f) {
    // O Composer carrega uma vez só cada arquivo de funções, pelo código dele. Com o mesmo código, as funções
    // da biblioteca de um plugin deixariam de ser carregadas, porque as nossas (com prefixo) vieram antes.
    $arquivo = "$nucleo/vendor/composer/$f.php";
    file_put_contents($arquivo, (string) preg_replace("/^(\s*')([0-9a-f]{32}' => .*\.php')/m", '${1}agentpress-${2}', (string) file_get_contents($arquivo)));
}
foreach (['composer.lock', 'scoper-autoload.php', 'vendor/scoper-autoload.php'] as $f) {
    is_file("$nucleo/$f") && unlink("$nucleo/$f");
}

echo "4/5 pasta pública\n";
foreach (['index.php', '.htaccess', 'assets'] as $item) {
    copiar("$raiz/public/$item", "$trabalho/pacote/$item", static fn (string $f): bool => !str_starts_with(basename($f), '.'));
    // A cópia de dentro do núcleo é a que a atualização publica, para frente ou de volta. Não pode se chamar
    // "public": é por essa pasta que core/cron.php sabe que está no código-fonte, e não em um site instalado.
    copiar("$raiz/public/$item", "$nucleo/publicar/$item", static fn (string $f): bool => !str_starts_with(basename($f), '.'));
}
copiar("$raiz/docs/nginx.conf.exemplo", "$nucleo/nginx.conf.exemplo");
copiar("$raiz/tools/pacote/LEIA-ME.txt", "$trabalho/pacote/LEIA-ME.txt");

echo "5/5 arquivo ZIP\n";
is_dir($destino) || mkdir($destino, 0o755, true);
$zip = "$destino/agentpress-$versao.zip";
is_file($zip) && unlink($zip);
$z = new ZipArchive();
$z->open($zip, ZipArchive::CREATE | ZipArchive::EXCL) === true || parar("Não criou $zip");
$total = 0;
// A data sai do conteúdo: a mesma para o mesmo pacote e outra para um diferente. Com uma data única, o OPcache
// não veria que os arquivos foram trocados à mão e misturaria código dos dois.
$data = (gmmktime(0, 0, 0, 1, 1, 2026) ?: 0) + 2 * (hexdec(substr($resumo, 0, 7)) % (150 * 43_200));
foreach (arquivos("$trabalho/pacote") as $f) {
    $z->addFile("$trabalho/pacote/$f", $f);
    // Data e permissão fixas: sem isso, dois pacotes iguais teriam bytes diferentes.
    $z->setMtimeName($f, $data);
    $z->setExternalAttributesName($f, ZipArchive::OPSYS_UNIX, 0o100644 << 16);
    $z->setCompressionName($f, ZipArchive::CM_DEFLATE, 9);
    ++$total;
}
$z->close() || parar("Não gravou $zip");
$sha = (string) hash_file('sha256', $zip);
file_put_contents("$zip.sha256", $sha . '  ' . basename($zip) . "\n");
rodar('rm -r ' . escapeshellarg($trabalho), sys_get_temp_dir());
printf("%s: %d arquivos, %.1f MB\nsha256 %s\n", basename($zip), $total, filesize($zip) / 1048576, $sha);
