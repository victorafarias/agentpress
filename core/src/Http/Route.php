<?php

declare(strict_types=1);

namespace AgentPress\Http;

/** Declara uma rota em um método de controlador. */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Route
{
    /**
     * @param string $path Endereço com trechos entre chaves, ex.: /painel/conteudo/{id}
     * @param string $area public, panel ou machine. Define cabeçalhos, sessão e HTTPS.
     * @param string $role papel mínimo no painel: viewer, admin ou owner; vazio = sem login
     * @param bool $sudo exige confirmação recente de senha
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $area = 'public',
        public string $role = '',
        public bool $sudo = false,
        public bool $csrf = true,
    ) {
    }
}
