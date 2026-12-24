<?php

/*
 * Vigia da versão recém-instalada. index.php carrega este arquivo da versão ANTERIOR, que já se sabe que funciona,
 * enquanto a nova está em prova. Se a nova não abrir, a anterior volta para o lugar no fim da mesma requisição.
 */

declare(strict_types=1);

use AgentPress\Update\Swap;

require_once __DIR__ . '/src/Update/Swap.php';

(static function (string $public): void {
    $note = Swap::trial($public);
    if ($note === null) {
        return;
    }
    $since = is_int($note['since'] ?? null) ? $note['since'] : 0;
    if (!is_file($public . '/agentpress/core/boot.php')) {
        // A troca parou entre as duas renomeações. index.php já atende com a anterior; passado um instante, ela volta ao nome certo.
        if ($since < time() - 5) {
            Swap::back($public, Swap::INTERRUPTED);
        }

        return;
    }
    if (is_string($note['give_up'] ?? null)) {
        // A tarefa de atualização testou a versão nova e a recusou.
        Swap::back($public, $note['give_up']);

        return;
    }
    if (!isset($note['fresh'])) {
        // Primeira visita depois da troca. Se ela foi feita pelo agendador, este servidor ainda guarda o código antigo em memória.
        Swap::saveTrial($public, ['fresh' => true] + $note);
        Swap::forgetCompiled($public);
    }
    register_shutdown_function(static function () use ($public, $since): void {
        $note = Swap::trial($public);
        if ($note === null) {
            return;
        }
        $e = error_get_last();
        $fatal = $e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
        // Falta de memória e de tempo dependem do pedido, e erro em outra pasta é de plugin: não condenam a versão.
        $core = $fatal && str_starts_with(str_replace('\\', '/', $e['file']), str_replace('\\', '/', $public) . '/agentpress/') && preg_match('/Allowed memory size|Maximum execution time/', $e['message']) !== 1;
        if ($core) {
            Swap::back($public, $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
            if (!headers_sent() && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) && is_string($_SERVER['REQUEST_URI'] ?? null)) {
                // Quem estava visitando recebe a mesma página da versão que voltou.
                header('HTTP/1.1 302 Found', true, 302);
                header('Cache-Control: no-store');
                header('Location: ' . preg_replace('#^//+#', '/', $_SERVER['REQUEST_URI']));
            }

            return;
        }
        if (!$fatal && http_response_code() === 500) {
            $note['failures'] = (is_int($note['failures'] ?? null) ? $note['failures'] : 0) + 1;
            if ($note['failures'] >= 5) {
                Swap::back($public, 'HTTP 500 x' . $note['failures']);
            } else {
                Swap::saveTrial($public, $note);
            }

            return;
        }
        if ($since < time() - 900) {
            Swap::accept($public);
        }
    });
})(dirname(__DIR__, 2));
