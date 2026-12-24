<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

/** O que a checagem achou. Erro impede a ativação; aviso, não. */
final class Findings
{
    /** @var list<array{code: string, file: string, line: int, params: array<string, string|int>}> */
    public array $errors = [];
    /** @var list<array{code: string, file: string, line: int, params: array<string, string|int>}> */
    public array $warnings = [];

    /** @param array<string, string|int> $params */
    public function error(string $code, string $file, int $line = 0, array $params = []): void
    {
        $this->errors[] = ['code' => $code, 'file' => $file, 'line' => $line, 'params' => $params];
    }

    /** @param array<string, string|int> $params */
    public function warning(string $code, string $file, int $line = 0, array $params = []): void
    {
        $this->warnings[] = ['code' => $code, 'file' => $file, 'line' => $line, 'params' => $params];
    }
}
