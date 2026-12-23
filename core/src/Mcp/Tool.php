<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** Contrato de uma ferramenta, independente do SDK. */
final readonly class Tool
{
    /**
     * @param string|null $scope permissão exigida; null = qualquer token válido
     * @param array<string, mixed> $input esquema JSON da entrada
     * @param \Closure(array<string, mixed>, ToolContext): array<string, mixed> $handler
     * @param array<string, mixed>|null $output esquema JSON da saída
     * @param bool $transactional execução, resposta repetível e auditoria na mesma transação
     * @param bool $sensitive leitura que também entra na auditoria
     * @param list<string> $personal argumentos com dados pessoais, que a auditoria registra sem o valor
     */
    public function __construct(
        public string $name,
        public ?string $scope,
        public string $description,
        public array $input,
        public \Closure $handler,
        public bool $write = false,
        public bool $transactional = true,
        public bool $destructive = false,
        public bool $sensitive = false,
        public ?array $output = null,
        public string $title = '',
        public array $personal = [],
    ) {
    }

    /**
     * Esquema mostrado ao agente. Toda escrita aceita idempotency_key.
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $s = $this->input;
        if ($this->write) {
            $p = $s['properties'] ?? [];
            $s['properties'] = (is_array($p) ? $p : (array) $p) + ['idempotency_key' => S::str('Any unique string. Repeating the call with the same key returns the first result instead of acting twice.', 120)];
        }

        return $s;
    }
}
