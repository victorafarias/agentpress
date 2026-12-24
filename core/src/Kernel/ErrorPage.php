<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

use AgentPress\I18n\Translator;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Páginas de erro do sistema. Não usam banco nem o tema do site, que podem ser a causa do erro. */
final class ErrorPage
{
    /** @param array<string, string|int> $params */
    public static function response(Paths $paths, Request $request, int $status, string $key, array $params, string $area, string $locale): Response
    {
        $t = new Translator($paths->root . '/core/lang');
        $t->setLocale($locale);
        $title = $t->t($key . '.title', $params);
        $text = $t->t($key . '.text', $params);
        if ($area === 'machine' || str_contains((string) $request->headers->get('Accept'), 'application/json')) {
            return new JsonResponse(['error' => str_replace('error.', '', $key), 'message' => $title . ' ' . $text] + ($params === [] ? [] : ['details' => $params]), $status);
        }
        $code = isset($params['code']) ? '<p class="codigo">' . htmlspecialchars($t->t('error.code', ['code' => $params['code']])) . '</p>' : '';
        $css = Json::encode($request->getBasePath() . '/assets/sistema.css');
        $html = '<!doctype html><html lang="' . $t->locale() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>'
            . htmlspecialchars($title) . '</title><link rel="stylesheet" href=' . $css . '></head><body class="aviso"><main><h1>' . htmlspecialchars($title) . '</h1><p>' . htmlspecialchars($text) . '</p>' . $code
            . '<p><a href="' . ($area === 'panel' ? $request->getBasePath() . '/painel' : $request->getBasePath() . '/') . '">' . htmlspecialchars($t->t('error.back')) . '</a></p></main></body></html>';

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * Escreve a resposta de uma requisição que um plugin derrubou. Roda no encerramento do PHP.
     *
     * @param array<string, mixed> $failure
     * @param bool $again a versão que falhou já saiu do ar, então vale pedir a mesma página de novo
     */
    public static function afterCrash(Paths $paths, bool $machine, string $plugin, string $point, array $failure, bool $again): void
    {
        $request = Request::createFromGlobals();
        if ($machine) {
            // O agente que chamou recebe uma resposta do protocolo, com o que precisa para consertar.
            $call = json_decode((string) @file_get_contents('php://input'), true);
            header('HTTP/1.1 200 OK', true, 200);
            header('Content-Type: application/json');
            $where = Data::str($failure, 'file') === '' ? $point : Data::str($failure, 'file') . ':' . Data::int($failure, 'line');
            echo Json::encode(['jsonrpc' => '2.0', 'id' => is_array($call) ? $call['id'] ?? null : null, 'error' => ['code' => -32603, 'message' => 'The plugin "' . $plugin . '" stopped this request (' . Data::str($failure, 'kind') . ') at ' . $where . '. The other tools keep working: call plugin_read to see the incident.']]);

            return;
        }
        if ($again && $request->isMethodSafe()) {
            // Depois de um erro fatal o PHP já escreveu a linha de situação 500, e http_response_code() não a troca.
            header('HTTP/1.1 302 Found', true, 302);
            header('Cache-Control: no-store');
            header('Location: ' . $request->getRequestUri());

            return;
        }
        $r = self::response($paths, $request, 500, 'error.plugin', [], 'public', str_starts_with(strtolower($request->headers->get('Accept-Language') ?? 'pt'), 'pt') ? 'pt-BR' : 'en');
        $r->headers->set('Cache-Control', 'no-store');
        $r->send(false);
    }
}
