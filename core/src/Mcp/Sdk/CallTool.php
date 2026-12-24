<?php

declare(strict_types=1);

namespace AgentPress\Mcp\Sdk;

use AgentPress\Mcp\Catalog;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;

/** @implements RequestHandlerInterface<CallToolResult> */
final readonly class CallTool implements RequestHandlerInterface
{
    public function __construct(private Catalog $catalog)
    {
    }

    public function supports(Request $request): bool
    {
        return $request instanceof CallToolRequest;
    }

    /** @return Response<CallToolResult>|Error */
    public function handle(Request $request, SessionInterface $session): Response|Error
    {
        assert($request instanceof CallToolRequest);
        $o = $this->catalog->call($request->name, Data::toMap(self::plain($request->arguments)));
        if ($o === null) {
            return Error::forInvalidParams('Unknown tool: ' . $request->name . '. Call tools/list to see what this token can use.', $request->getId());
        }
        $data = $o->data === [] ? new \stdClass() : $o->data;

        // structuredContent para quem lê dados; o mesmo JSON em texto para clientes antigos.
        return new Response($request->getId(), new CallToolResult([new TextContent(Json::encode($data))], $o->error, $data));
    }

    /** O SDK entrega os objetos de dentro como stdClass. As ferramentas, inclusive as de plugins, trabalham com listas e mapas do PHP. */
    private static function plain(mixed $v): mixed
    {
        if ($v instanceof \stdClass) {
            $v = (array) $v;
        }

        return is_array($v) ? array_map(self::plain(...), $v) : $v;
    }
}
