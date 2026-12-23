<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;

/** Pedido de autorização já conferido, à espera da decisão da pessoa. */
final readonly class Request
{
    /** @param list<string> $scopes permissões que o aplicativo pediu */
    public function __construct(public AuthorizationRequestInterface $inner, public Client $client, public string $redirectUri, public string $state, public string $challenge, public array $scopes)
    {
    }

    /** Para onde a resposta vai: o domínio, ou o esquema do aplicativo instalado. */
    public function destination(): string
    {
        $host = (string) parse_url($this->redirectUri, PHP_URL_HOST);

        return in_array(parse_url($this->redirectUri, PHP_URL_SCHEME), ['http', 'https'], true) ? $host : explode(':', $this->redirectUri)[0] . '://';
    }

    public function local(): bool
    {
        return parse_url($this->redirectUri, PHP_URL_SCHEME) !== 'https';
    }
}
