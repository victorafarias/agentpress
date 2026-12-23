<?php

// Reprova dependência com licença incompatível com a GPL-3.0-or-later e uso do SDK do MCP fora do adaptador.

declare(strict_types=1);

$root = dirname(__DIR__);
$allowed = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'ISC', 'LGPL-2.1-or-later', 'LGPL-3.0-or-later', 'GPL-3.0-or-later'];
$bad = [];
$lock = json_decode((string) file_get_contents($root . '/composer.lock'), true);
foreach ($lock['packages'] ?? [] as $p) {
    if (array_intersect($p['license'] ?? [], $allowed) === []) {
        $bad[] = $p['name'] . ': ' . implode(', ', $p['license'] ?? ['sem licença']);
    }
}
echo count($lock['packages'] ?? []) . " dependências conferidas\n";
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/core/src', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $path = str_replace('\\', '/', $f->getPathname());
    if ($f->getExtension() === 'php' && !str_contains($path, '/Mcp/Sdk/') && preg_match('/^use Mcp\\\\|\\\\Mcp\\\\(Server|Schema)\\\\/m', (string) file_get_contents($path)) === 1) {
        $bad[] = $path . ': usa o SDK do MCP fora do adaptador';
    }
}
echo $bad === [] ? "Tudo certo\n" : implode("\n", $bad) . "\n";
exit($bad === [] ? 0 : 1);
