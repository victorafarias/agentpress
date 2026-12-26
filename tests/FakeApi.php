<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use Psr\Container\ContainerInterface;

/** A API de fora, sem rede: guarda o que recebeu e responde o que o teste mandar. As conferências de endereço são as de verdade. */
final class FakeApi extends SafeHttp
{
    /** @var list<array{url: string, headers: array<string, string>, body: mixed, raw: string}> */
    public array $calls = [];

    /** @var array{int, string}|FetchError */
    public array|FetchError $answer = [201, '{"id": 1}'];

    public string $ip = '93.184.216.34';

    public function request(string $method, string $url, array $headers, string $payload, int $maxBytes, int $seconds): array
    {
        $this->target($url);
        $this->calls[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($payload, true), 'raw' => $payload];

        return $this->answer instanceof FetchError ? throw $this->answer : [$this->answer[0], $this->answer[1], 'application/json'];
    }

    protected function resolve(string $host): array
    {
        return [$this->ip];
    }

    public function in(Browser $b): Browser
    {
        $b->prepare = function (ContainerInterface $c): void {
            if ($c instanceof \Symfony\Component\DependencyInjection\Container && !$c->initialized(SafeHttp::class)) {
                $c->set(SafeHttp::class, $this);
            }
        };

        return $b;
    }
}
