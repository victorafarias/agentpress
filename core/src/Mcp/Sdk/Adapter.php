<?php

declare(strict_types=1);

namespace AgentPress\Mcp\Sdk;

use AgentPress\Kernel\Version;
use AgentPress\Mcp\Catalog;
use Mcp\Schema\ServerCapabilities;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Única parte do sistema que conhece o SDK do MCP (a CI reprova o contrário).
 * O SDK cuida do protocolo nas duas versões, sem sessão; listar e chamar ferramentas é com o Catalog.
 */
final readonly class Adapter
{
    public function __construct(private LoggerInterface $log)
    {
    }

    public function handle(Request $request, Catalog $catalog, string $host, string $instructions): Response
    {
        $f = new Psr17Factory();
        $server = Server::builder()
            ->setServerInfo('AgentPress', Version::CURRENT)
            ->setInstructions($instructions)
            ->setCapabilities(new ServerCapabilities(tools: true, toolsListChanged: false, resources: false, resourcesSubscribe: false, resourcesListChanged: false, prompts: false, promptsListChanged: false, logging: false, completions: false))
            ->setLogger($this->log)
            ->addRequestHandler(new ListTools($catalog))
            ->addRequestHandler(new CallTool($catalog))
            ->addRequestHandler(new NotOffered())
            ->build();
        $transport = new StreamableHttpTransport(
            (new PsrHttpFactory($f, $f, $f, $f))->createRequest($request),
            $f,
            $f,
            $this->log,
            middleware: [
                // O token vai no cabeçalho, nunca em cookie: liberar outras origens não expõe sessão nenhuma.
                new CorsMiddleware(['*']),
                new DnsRebindingProtectionMiddleware([$host, 'localhost', '127.0.0.1', '[::1]'], ['*'], $f, $f),
            ],
        );
        $psr = $server->run($transport);

        return (new HttpFoundationFactory())->createResponse($psr);
    }
}
