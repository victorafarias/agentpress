<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Http\Router;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\Validator;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Theme\Components;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use AgentPress\Theme\TemplateError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Passos do ensaio que não são páginas. Só atende o próprio site, com uma autorização aberta por Rehearsal. */
final readonly class RehearsalController
{
    public function __construct(private Context $ctx, private Trials $trials, private Host $host, private Components $components, private Renderer $renderer, private Router $router)
    {
    }

    // Sem token de formulário: quem chama é o servidor, e a autorização é o cabeçalho conferido em Trials.
    #[Route('POST', '/_ap/ensaio', csrf: false)]
    public function step(): Response
    {
        $t = $this->trials->current ?? throw new HttpError(404, 'error.not_found');
        $in = Json::map((string) $this->ctx->request->getContent());
        $slug = Data::str($in, 'plugin');
        // Se o processo morrer daqui em diante, a falta do "done" mostra que foi o plugin.
        $t->record('started', []);
        $out = match (Data::str($in, 'step')) {
            'load' => $this->load($slug),
            'component' => $this->component(Data::str($in, 'name')),
            'event' => ['handlers' => $this->host->deliver($slug, Data::str($in, 'name'), Data::map($in, 'data'), true)],
            'job' => ['found' => $this->host->job($slug, Data::str($in, 'name'), Data::map($in, 'data'), true)],
            'schedule' => $this->schedule($slug, Data::str($in, 'name')),
            'tool' => $this->tool($slug, Data::str($in, 'name'), Data::map($in, 'data')),
            default => throw new HttpError(404, 'error.not_found'),
        };
        $t->record('done', []);

        return new JsonResponse($out, 200, ['Cache-Control' => 'no-store']);
    }

    /** @return array<string, mixed> */
    private function load(string $slug): array
    {
        $live = $this->host->live();
        $p = $live[$slug]['plugin'] ?? null;
        if ($p === null) {
            return ['loaded' => false];
        }
        try {
            $this->host->compileAll($p);
        } catch (\Throwable) {
            // Já anotado como falha do ensaio.
        }
        $conflicts = $this->host->handlerProblems($slug);
        foreach ($live[$slug]['registry']->items()['routes'] as $r) {
            $sample = (string) preg_replace('/\{[a-z_]+\}/', 'x1', $r['path']);
            if (is_array($this->router->match($r['method'], $sample))) {
                $conflicts[] = $r['method'] . ' ' . $r['path'] . ' already belongs to the system';
            }
            foreach ($live as $other => $l) {
                foreach ($other === $slug ? [] : $l['registry']->items()['routes'] as $o) {
                    if ($o['method'] === $r['method'] && $o['path'] === $r['path']) {
                        $conflicts[] = $r['method'] . ' ' . $r['path'] . ' already belongs to the plugin ' . $other;
                    }
                }
            }
        }
        foreach ($live[$slug]['registry']->items()['tools'] as $t) {
            foreach (Validator::schemaErrors($t->input) as $e) {
                $conflicts[] = 'tool ' . $t->name . ': invalid input schema: ' . $e;
            }
        }

        return ['loaded' => true, 'summary' => $this->host->summary($slug), 'conflicts' => $conflicts];
    }

    /** @return array<string, mixed> */
    private function component(string $handle): array
    {
        $this->renderer->begin(new PageState(null, null, true));
        try {
            return ['html' => mb_strcut($this->renderer->preview($handle, Data::map($this->components->find($handle) ?? [], 'example')), 0, 4000)];
        } catch (TemplateError $e) {
            return ['error' => $e->getMessage(), 'line' => $e->atLine];
        }
    }

    /** @return array<string, mixed> */
    private function schedule(string $slug, string $name): array
    {
        return ['found' => $this->host->schedule($slug, $name)];
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private function tool(string $slug, string $name, array $args): array
    {
        try {
            return ['result' => $this->host->tool($slug, $name, $args)];
        } catch (ToolError $e) {
            return ['error' => $e->getMessage()];
        }
    }
}
