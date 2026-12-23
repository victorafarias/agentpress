<?php

/**
 * Servidor MCP mínimo para a suíte oficial de conformidade: o mesmo adaptador do produto com um catálogo fixo.
 * Uma ferramenta aberta (test_simple_text) e uma que exige o token fixo "prova".
 * Uso: php -S 0.0.0.0:8190 tests/Conformance/servidor.php
 */

declare(strict_types=1);

use AgentPress\Mcp\Catalog;
use AgentPress\Mcp\Outcome;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Sdk\Adapter;
use AgentPress\Mcp\Tool;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$request = Request::createFromGlobals();
$allowed = $request->headers->get('Authorization') === 'Bearer prova';

$catalog = new class($allowed) implements Catalog {
    public function __construct(private readonly bool $allowed)
    {
    }

    public function list(): array
    {
        $none = static fn (): array => [];
        $schema = json_decode((string) file_get_contents(__DIR__ . '/json-schema-2020-12.json'), true);

        return array_values(array_filter([
            new Tool('test_simple_text', null, 'Returns simple text.', S::obj([]), $none),
            new Tool('test_error_handling', null, 'Always returns an error.', S::obj([]), $none),
            new Tool('json_schema_2020_12_tool', null, 'Tool with JSON Schema 2020-12 features.', is_array($schema) ? $schema : [], $none),
            $this->allowed ? new Tool('test_with_token', null, 'Only listed with the fixed token.', S::obj([]), $none) : null,
        ]));
    }

    public function call(string $name, array $arguments): ?Outcome
    {
        return match (true) {
            $name === 'test_simple_text' => new Outcome(['text' => 'This is a simple text response for testing.']),
            $name === 'test_error_handling' => new Outcome(['error' => ['code' => 'test', 'message' => 'This tool intentionally returns an error for testing']], true),
            $name === 'json_schema_2020_12_tool' => new Outcome(['ok' => true]),
            $name === 'test_with_token' && $this->allowed => new Outcome(['text' => 'The token was accepted.']),
            default => null,
        };
    }
};

(new Adapter(new NullLogger()))->handle($request, $catalog, 'localhost', 'Conformance fixture.')->send();
