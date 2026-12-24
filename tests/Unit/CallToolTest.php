<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Mcp\Catalog;
use AgentPress\Mcp\Outcome;
use AgentPress\Mcp\Sdk\CallTool;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Server\Session\SessionInterface;
use PHPUnit\Framework\TestCase;

/** O que chega por HTTP é igual ao que os testes passam direto: listas e mapas do PHP, sem objetos do SDK no meio. */
final class CallToolTest extends TestCase
{
    public function testNestedObjectsArriveAsMaps(): void
    {
        $catalog = new class implements Catalog {
            /** @var array<string, mixed> */
            public array $got = [];

            public function list(): array
            {
                return [];
            }

            public function call(string $name, array $arguments): Outcome
            {
                $this->got = $arguments;

                return new Outcome([]);
            }
        };
        $request = '{"name": "x", "arguments": {"schema": {"properties": {"days": {"type": "array", "items": {"type": "object"}}}}, "list": [{"a": 1}, []], "empty": {}}}';
        $params = json_decode($request, false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $params);
        (new CallTool($catalog))->handle((new CallToolRequest('x', (array) $params->arguments))->withId(1), $this->createStub(SessionInterface::class));
        self::assertSame(['schema' => ['properties' => ['days' => ['type' => 'array', 'items' => ['type' => 'object']]]], 'list' => [['a' => 1], []], 'empty' => []], $catalog->got);
    }
}
