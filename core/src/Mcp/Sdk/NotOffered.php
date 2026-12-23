<?php

declare(strict_types=1);

namespace AgentPress\Mcp\Sdk;

use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\Request\CompletionCompleteRequest;
use Mcp\Schema\Request\GetPromptRequest;
use Mcp\Schema\Request\ListPromptsRequest;
use Mcp\Schema\Request\ListResourcesRequest;
use Mcp\Schema\Request\ListResourceTemplatesRequest;
use Mcp\Schema\Request\ReadResourceRequest;
use Mcp\Schema\Request\ResourceSubscribeRequest;
use Mcp\Schema\Request\ResourceUnsubscribeRequest;
use Mcp\Schema\Request\SetLogLevelRequest;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;

/**
 * O SDK responde a prompts, recursos e registros mesmo sem anunciá-los. O AgentPress só oferece ferramentas,
 * então esses métodos devem dizer que não existem.
 *
 * @implements RequestHandlerInterface<never>
 */
final class NotOffered implements RequestHandlerInterface
{
    private const METHODS = [
        ListPromptsRequest::class, GetPromptRequest::class, ListResourcesRequest::class, ListResourceTemplatesRequest::class, ReadResourceRequest::class,
        ResourceSubscribeRequest::class, ResourceUnsubscribeRequest::class, CompletionCompleteRequest::class, SetLogLevelRequest::class,
    ];

    public function supports(Request $request): bool
    {
        return in_array($request::class, self::METHODS, true);
    }

    public function handle(Request $request, SessionInterface $session): Error
    {
        return Error::forMethodNotFound('This server only offers tools.', $request->getId());
    }
}
