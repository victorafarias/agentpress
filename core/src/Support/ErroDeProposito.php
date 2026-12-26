<?php

declare(strict_types=1);

namespace AgentPress\Support;

/** Existe por um envio só: prova que a integração contínua recusa um erro de tipo (tarefa 0.3). */
final class ErroDeProposito
{
    public static function numero(): int
    {
        return 'isto não é um número';
    }
}
