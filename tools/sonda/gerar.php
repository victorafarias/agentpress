<?php

// Gera agentpress-sonda.php, a sonda em arquivo único, a partir da mesma classe usada pelo instalador.
declare(strict_types=1);

$src = (string) file_get_contents(__DIR__ . '/../../installer/src/Probe.php');
$class = (string) preg_replace(['/^<\?php\s*declare\(strict_types=1\);\s*namespace [^;]+;/', '/\bfinal class Probe\b/'], ['', 'final class AgentPressSonda'], $src);
$out = <<<'PHP'
<?php
// Sonda de hospedagem do AgentPress. Envie este arquivo para a pasta pública do site e abra
// https://seudominio/agentpress-sonda.php no navegador. O relatório não contém senhas nem caminhos.
// Por segurança, ele para de funcionar 24 horas depois do envio. Apague-o quando terminar.
declare(strict_types=1);

$chave = hash('sha256', __FILE__ . '|' . filemtime(__FILE__) . '|' . fileinode(__FILE__) . '|' . php_uname('n'));
$r = AgentPressSonda::respond($chave, sys_get_temp_dir());
if ($r !== null) {
    header('Content-Type: application/json');
    echo $r;
    exit;
}
if (filemtime(__FILE__) < time() - 86400) {
    http_response_code(410);
    exit('A sonda expirou. Envie o arquivo de novo.');
}
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || ($_SERVER['SERVER_PORT'] ?? '') === '443';
$base = ($https ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) . rtrim(dirname((string) $_SERVER['SCRIPT_NAME']), '/\\');
// Regras de endereço e de proteção iguais às do AgentPress, só durante a medição.
$ht = __DIR__ . '/.htaccess';
$antes = is_file($ht) ? file_get_contents($ht) : null;
$arquivo = basename(__FILE__);
$regras = "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{HTTP:Authorization} .\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\nRewriteRule ^agentpress(-dados)?(/|$) - [F,L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteRule ^(agentpress-teste|\\.well-known/agentpress-teste) $arquivo [L]\n</IfModule>\n";
$mexeu = @file_put_contents($ht, $regras . ($antes ?? '')) !== false;
register_shutdown_function(static function () use ($ht, $antes, $mexeu): void {
    if ($mexeu) {
        $antes === null ? @unlink($ht) : file_put_contents($ht, $antes);
    }
});
$sonda = new AgentPressSonda(__DIR__, $base . '/' . $arquivo, $base, $chave, sys_get_temp_dir());
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['sonda' => 1, 'quando' => gmdate('Y-m-d\TH:i:s\Z'), 'resultado' => $sonda->run()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
PHP;
$target = $argv[1] ?? __DIR__ . '/../../build/agentpress-sonda.php';
@mkdir(dirname($target), 0o755, true);
file_put_contents($target, $out . "\n" . trim($class) . "\n");
echo $target, "\n";
// A medição já é um arquivo só. Vai junto para quem testa uma hospedagem pegar os dois no mesmo lugar.
$measure = dirname($target) . '/agentpress-medir.php';
copy(__DIR__ . '/medir.php', $measure);
echo $measure, "\n";
