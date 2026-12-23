<?php

declare(strict_types=1);

namespace AgentPress\Mcp\Sdk;

use AgentPress\Mcp\Catalog;
use AgentPress\Mcp\Tool as OwnTool;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\ListToolsResult;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;

/** @implements RequestHandlerInterface<ListToolsResult> */
final readonly class ListTools implements RequestHandlerInterface
{
    public function __construct(private Catalog $catalog)
    {
    }

    public function supports(Request $request): bool
    {
        return $request instanceof ListToolsRequest;
    }

    /** @return Response<ListToolsResult> */
    public function handle(Request $request, SessionInterface $session): Response
    {
        return new Response($request->getId(), new ListToolsResult(array_map(self::convert(...), $this->catalog->list())));
    }

    private static function convert(OwnTool $t): Tool
    {
        /** @var array{type: 'object', properties?: array<string, mixed>, required?: string[]|null} $input */
        $input = $t->schema();
        /** @var array{type: 'object', properties?: array<string, mixed>, required?: string[]|null}|null $output */
        $output = $t->output;

        return new Tool(
            $t->name,
            $t->title === '' ? null : $t->title,
            $input,
            $t->description,
            new ToolAnnotations(readOnlyHint: !$t->write, destructiveHint: $t->write ? $t->destructive : null, idempotentHint: null, openWorldHint: false),
            outputSchema: $output,
        );
    }
}
