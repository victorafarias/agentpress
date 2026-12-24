<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Plugins\Trial;

/** Chamadas a outros sistemas: só HTTPS, só os domínios declarados, nunca a rede interna. Falha de rede não lança erro. */
final readonly class Http
{
    /**
     * @internal
     *
     * @param list<string> $hosts
     */
    public function __construct(private SafeHttp $http, private array $hosts, private ?Trial $trial)
    {
    }

    /** @param array<string, string> $headers */
    public function get(string $url, array $headers = [], int $timeout = 10): HttpResponse
    {
        return $this->request('GET', $url, $headers, '', $timeout);
    }

    /**
     * @param array<string, mixed>|string $data
     * @param array<string, string> $headers
     */
    public function post(string $url, array|string $data, array $headers = [], int $timeout = 10): HttpResponse
    {
        return $this->request('POST', $url, $headers + (is_array($data) ? ['Content-Type' => 'application/json'] : []), is_array($data) ? json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $data, $timeout);
    }

    /** @param array<string, string> $headers */
    public function request(string $method, string $url, array $headers = [], string $body = '', int $timeout = 10): HttpResponse
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!in_array($host, $this->hosts, true)) {
            throw new \InvalidArgumentException("\"$host\" is not declared in plugin.json (\"external_hosts\") nor filled in a setting of type url");
        }
        if ($this->trial?->record('http', ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => mb_strcut($body, 0, 2000)]) === true) {
            // No ensaio nada sai do servidor.
            return new HttpResponse(200, '');
        }
        try {
            [$status, $text] = $this->http->request(strtoupper($method), $url, $headers, $body, 2_000_000, max(1, min(30, $timeout)));

            return new HttpResponse($status, $text);
        } catch (FetchError $e) {
            return new HttpResponse(0, '', $e->why);
        }
    }
}
