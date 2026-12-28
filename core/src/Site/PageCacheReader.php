<?php

declare(strict_types=1);

namespace AgentPress\Site;

/**
 * Serve a página pronta antes de carregar o núcleo. Não usa nenhuma biblioteca nem o banco.
 * Quem grava os arquivos é PageCache.
 */
final class PageCacheReader
{
    /** Parâmetros de campanha não mudam a página: a medição os lê no navegador. */
    private const IGNORED = '/^(utm_[a-z_]+|gclid|fbclid|ttclid|msclkid|gbraid|wbraid|ref)$/D';

    /** @param bool $close entrega a página inteira antes de o processo terminar, porque ainda há trabalho a fazer */
    public static function serve(string $data, bool $close = false): bool
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (($method !== 'GET' && $method !== 'HEAD') || PHP_SAPI === 'cli') {
            return false;
        }
        if (isset($_SERVER['HTTP_X_AGENTPRESS_ENSAIO'])) {
            // Ensaio de plugin: a página precisa ser montada de verdade.
            return false;
        }
        foreach (array_keys($_COOKIE) as $name) {
            // Membro conectado ou prévia aberta: a página pode ser outra.
            if (str_contains((string) $name, 'ap_membro') || str_contains((string) $name, 'ap_previa')) {
                return false;
            }
        }
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '';
        $key = self::key($host, $uri);
        if ($key === null) {
            return false;
        }
        $file = self::file($data . '/storage/paginas', $key);
        $raw = is_file($file) ? @file_get_contents($file) : false;
        if ($raw === false || ($nl = strpos($raw, "\n")) === false) {
            return false;
        }
        $meta = json_decode(substr($raw, 0, $nl), true);
        if (!is_array($meta) || !is_int($meta['expira'] ?? null) || $meta['expira'] < time()) {
            return false;
        }
        $etag = is_string($meta['etag'] ?? null) ? $meta['etag'] : '';
        foreach (is_array($meta['cabecalhos'] ?? null) ? $meta['cabecalhos'] : [] as $k => $v) {
            if (is_string($k) && is_string($v)) {
                header($k . ': ' . $v);
            }
        }
        header('ETag: ' . $etag);
        header('X-AgentPress-Cache: sim');
        header_remove('X-Powered-By');
        if ($etag !== '' && str_contains(is_string($_SERVER['HTTP_IF_NONE_MATCH'] ?? null) ? $_SERVER['HTTP_IF_NONE_MATCH'] : '', trim($etag, 'W/'))) {
            http_response_code(304);

            return true;
        }
        http_response_code(is_int($meta['status'] ?? null) ? $meta['status'] : 200);
        if ($close && !function_exists('fastcgi_finish_request') && !function_exists('litespeed_finish_request')) {
            header('Content-Length: ' . (strlen($raw) - $nl - 1));
            header('Connection: close');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
        }
        if ($method === 'GET') {
            echo substr($raw, $nl + 1);
        }

        return true;
    }

    /** Chave da página, ou null se o endereço tem parâmetros que podem mudar o resultado. */
    public static function key(string $host, string $uri): ?string
    {
        $q = strpos($uri, '?');
        if ($q !== false) {
            parse_str(substr($uri, $q + 1), $params);
            foreach (array_keys($params) as $name) {
                if (preg_match(self::IGNORED, (string) $name) !== 1) {
                    return null;
                }
            }
            $uri = substr($uri, 0, $q);
        }

        // O endereço vai como veio: sem a barra no fim, ele não está guardado, e o núcleo leva ao oficial.
        return hash('sha256', strtolower($host) . '|' . rawurldecode($uri));
    }

    public static function file(string $dir, string $key): string
    {
        return $dir . '/' . substr($key, 0, 2) . '/' . $key . '.html';
    }
}
