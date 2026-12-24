<?php

declare(strict_types=1);

/**
 * Prepara, confere e apaga o site de uma execução da avaliação. Quem chama é executar.mjs.
 *   php site.php preparar <nome> <cenário> <url>   → {"token": "..."}
 *   php site.php conferir <nome> <cenário> <etapa> (recebe {"resposta": "..."} na entrada) → {"falhas": [...], ...}
 *   php site.php antes <nome> <cenário> <etapa>    prepara a etapa seguinte de um cenário com mais de um pedido
 *   php site.php apagar <nome>
 */

use AgentPress\Agents\Agents;
use AgentPress\Audit\Actor;
use AgentPress\Database\Db;
use AgentPress\Installer\Setup;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\Scopes;
use AgentPress\Queue\Queue;
use AgentPress\Security\Passwords;
use AgentPress\Security\Totp;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

[, $cmd, $name] = $argv + [1 => '', 2 => ''];
if (preg_match('/^[a-z0-9_]{1,40}$/', $name) !== 1) {
    exit("nome inválido\n");
}
$base = $root . '/var/avaliacao/agentpress-testes/' . $name;
$db = 'ap_aval_' . $name;
putenv('AP_TEST_DB=' . (getenv('AP_TEST_DB') ?: 'mysql:3306'));
[$host, $port] = explode(':', (string) getenv('AP_TEST_DB'));
$paths = new Paths($root, $root . '/public', $base . '/dados');

if ($cmd === 'apagar') {
    Site::pdo()->exec("DROP DATABASE IF EXISTS `$db`");
    Site::remove($base);
    exit;
}
$scenarios = require __DIR__ . '/cenarios.php';
$sc = $scenarios[$argv[3] ?? ''] ?? exit("cenário inexistente\n");

if ($cmd === 'preparar') {
    Site::pdo()->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4");
    mkdir($base . '/dados', 0o777, true);
    $values = Setup::config((string) $argv[4], ['host' => $host, 'port' => (int) $port, 'name' => $db, 'user' => 'root', 'prefix' => 'ap_'], getenv('AP_TEST_DB_PASSWORD') ?: 'raiz');
    [$c, $owner] = Setup::run($paths, $values, [
        'locale' => 'pt-BR', 'site' => ['name' => $sc['site'] ?? 'Casa Aroeira', 'locale' => 'pt-BR', 'timezone' => 'America/Sao_Paulo', 'starter' => 'nenhum'],
        'account' => ['name' => 'Rita', 'email' => 'rita@example.com'], 'password_hash' => Passwords::hash(Site::PASSWORD),
        'privacy' => ['controller' => 'Casa Aroeira Ltda', 'contact' => 'rita@example.com', 'consent' => true],
    ]);
    Config::write($paths->config(), $values);
    if (isset($sc['preparo'])) {
        ($sc['preparo'])(new AgentPress\Tests\Avaliado($c, $owner, $paths));
        Kernel::service($c, Queue::class)->work(20);
    }
    $scopes = $sc['permissoes'] ?? Scopes::PROFILES['builder'];
    if (in_array('code:write', $scopes, true)) {
        // Código só vale para quem tem a verificação em duas etapas.
        $secret = Totp::secret();
        Kernel::service($c, Users::class)->enable2fa($owner, $secret, Totp::code($secret, intdiv(time(), 30)));
    }
    $agents = Kernel::service($c, Agents::class);
    $a = $agents->create('Avaliado', $owner, Actor::user($owner->id));
    [$token] = $agents->issue('personal', $a['id'], $scopes, '+1 day');
    echo json_encode(['token' => $token], JSON_THROW_ON_ERROR);
    exit;
}

$c = (new Kernel($paths))->container();
$owner = Kernel::service($c, Users::class)->owner() ?? exit("site sem proprietário\n");
$step = $sc['etapas'][(int) ($argv[4] ?? 0)] ?? $sc;
$in = json_decode((string) stream_get_contents(STDIN), true);
$s = new AgentPress\Tests\Avaliado($c, $owner, $paths, (string) ($in['resposta'] ?? ''));
if ($cmd === 'antes') {
    try {
        ($step['antes'])($s);
        echo '{"ok": true}';
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'erro' => $e->getMessage()]);
    }
    exit;
}
$calls = Kernel::service($c, Db::class)->rows("SELECT action, outcome, COUNT(*) AS n FROM {audit_log} WHERE action LIKE 'tool.%' AND actor_type = 'agent' AND actor_id = (SELECT MAX(id) FROM {agents}) GROUP BY action, outcome ORDER BY n DESC");
$errors = Kernel::service($c, Db::class)->rows("SELECT action, detail AS details FROM {audit_log} WHERE outcome <> 'ok' AND action LIKE 'tool.%' ORDER BY id LIMIT 30");
try {
    $fails = ($step['confere'])($s);
} catch (Throwable $e) {
    $fails = ['conferência interrompida: ' . $e->getMessage()];
}
echo json_encode(['falhas' => array_values(array_filter($fails)), 'ferramentas' => $calls, 'erros' => $errors], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
