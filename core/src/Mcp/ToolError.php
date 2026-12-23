<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/**
 * Erro que ensina. O código é estável; o texto (o que houve e o próximo passo) vem de
 * core/lang/<idioma>/ferramentas.php, nas chaves tool.<código> e tool.<código>.next.
 */
final class ToolError extends \RuntimeException
{
    /**
     * @param array<string, string|int> $params entram no texto
     * @param array<string, mixed> $details dados estruturados para o agente
     */
    public function __construct(public readonly string $error, public readonly array $params = [], public readonly array $details = [])
    {
        parent::__construct($error . ($params === [] ? '' : ' ' . implode(', ', array_map(static fn (string|int $v): string => (string) $v, $params))));
    }
}
