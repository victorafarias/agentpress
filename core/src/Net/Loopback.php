<?php

declare(strict_types=1);

namespace AgentPress\Net;

use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;

/** O site chamando a si mesmo: ensaios de plugins e conferência depois de atualizar. */
final class Loopback
{
    /** Como o servidor alcança a si mesmo: pelo endereço público ou pela própria máquina. */
    private ?string $route = null;

    public function __construct(private readonly Config $config, private readonly Settings $settings)
    {
    }

    /**
     * @param list<string> $headers
     *
     * @return array{int, string} situação e corpo; situação 0 se o servidor não alcança a si mesmo
     */
    public function request(string $method, string $path, string $body = '', array $headers = [], int $seconds = 20): array
    {
        $routes = $this->route !== null ? [$this->route] : array_values(array_unique([$this->settings->internal('loopback') === 'local' ? 'local' : 'public', 'public', 'local']));
        $status = 0;
        $text = '';
        foreach ($routes as $route) {
            [$status, $text] = $this->http($route, $method, $path, $body, $headers, $seconds);
            if ($status > 0 || $this->route !== null) {
                break;
            }
        }
        if ($this->route === null && $status > 0) {
            $this->route = $route;
            if ($this->settings->internal('loopback') !== $route) {
                $this->settings->setInternal('loopback', $route);
            }
        }

        return [$status, $text];
    }

    /**
     * @param list<string> $headers
     *
     * @return array{int, string}
     */
    private function http(string $route, string $method, string $path, string $body, array $headers, int $seconds): array
    {
        $url = $this->config->url() . $path;
        $h = curl_init($url);
        if ($h === false) {
            return [0, ''];
        }
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method === '' ? 'GET' : $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => max(1, $seconds), CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'AgentPress-Ensaio', CURLOPT_PROXY => '',
            // Um cache no caminho não conhece o ensaio e devolveria a página do público no lugar da que está em teste.
            CURLOPT_HTTPHEADER => [...$headers, 'Cache-Control: no-cache', 'Accept: text/html, application/json;q=0.9', 'Sec-Fetch-Site: same-origin', 'Accept-Encoding: identity'],
        ]);
        if ($method !== 'GET') {
            curl_setopt($h, CURLOPT_POSTFIELDS, $body);
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with($url, 'https') ? 443 : 80);
        // Em contêiner, a porta publicada não existe do lado de dentro.
        $inside = getenv('AGENTPRESS_LOOPBACK');
        if (is_string($inside) && $inside !== '') {
            curl_setopt($h, CURLOPT_CONNECT_TO, ["$host:$port:$inside"]);
        } elseif ($route === 'local') {
            // Hospedagens que não deixam o servidor sair e voltar pelo endereço público costumam aceitar pela própria máquina,
            // onde o certificado pode ser outro. A conversa não sai do servidor.
            curl_setopt($h, CURLOPT_CONNECT_TO, ["$host:$port:127.0.0.1:$port"]);
            curl_setopt($h, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($h, CURLOPT_SSL_VERIFYHOST, 0);
        }
        $r = curl_exec($h);

        return [(int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), is_string($r) ? $r : ''];
    }
}
