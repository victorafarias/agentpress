<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Support\Query;
use AgentPress\Support\VisitCookies;

/** O que um envio traz além das respostas: a página, os parâmetros dela, os cookies de atribuição e o token da verificação antirrobô. */
final readonly class Visit
{
    /** Espaços que não são campos. Um campo com o mesmo nome vale no lugar deles. */
    public const VALUES = ['page_url', 'turnstile_token'];

    /**
     * @param string $page endereço completo da página do formulário
     * @param array<array-key, mixed> $cookies vazio quando a pessoa não aceitou que eles sejam usados
     * @param string $token resposta do Turnstile, só quando é a API que a confere
     */
    public function __construct(public string $query, public string $page = '', private array $cookies = [], #[\SensitiveParameter] private string $token = '')
    {
    }

    public function parameter(string $name): ?string
    {
        return self::some(Query::value($this->query, $name));
    }

    public function cookie(string $name): ?string
    {
        return self::some(VisitCookies::value($this->cookies, $name));
    }

    public function value(string $name): ?string
    {
        return self::some(match ($name) {
            'page_url' => $this->page,
            'turnstile_token' => $this->token,
            default => '',
        });
    }

    private static function some(string $v): ?string
    {
        return $v === '' ? null : $v;
    }
}
