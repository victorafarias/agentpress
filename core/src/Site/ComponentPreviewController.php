<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Kernel\Config;
use AgentPress\Security\Crypto;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Theme\Components;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use AgentPress\Theme\TemplateError;
use Symfony\Component\HttpFoundation\Response;

/**
 * Um componente sozinho, com o exemplo dele e o tema do site, para o catálogo do painel mostrar em um quadro.
 * Fica fora do painel de propósito: o painel nunca abre em quadro. O endereço é assinado e vale por um dia.
 */
final readonly class ComponentPreviewController
{
    public function __construct(private Context $ctx, private Config $config, private Crypto $crypto, private Components $components, private Renderer $renderer, private PageParts $parts, private Settings $settings)
    {
    }

    public function url(string $handle): string
    {
        return $this->config->basePath() . '/_ap/componente?c=' . rawurlencode($handle) . '&a=' . $this->sign($handle, 'now');
    }

    #[Route('GET', '/_ap/componente')]
    public function show(): Response
    {
        $h = $this->ctx->query('c');
        $a = $this->ctx->query('a');
        $c = hash_equals($this->sign($h, 'now'), $a) || hash_equals($this->sign($h, '-1 day'), $a) ? $this->components->find($h) : null;
        if ($c === null) {
            throw new HttpError(404, 'error.not_found');
        }
        $s = new PageState(null, null, true);
        $this->renderer->begin($s);
        try {
            $html = $this->renderer->preview($h, Data::map($c, 'example'));
        } catch (TemplateError $e) {
            $html = '<div class="bloco bloco-erro"><p>' . htmlspecialchars($e->getMessage()) . '</p></div>';
        }
        $doc = '<!doctype html><html lang="' . htmlspecialchars($this->settings->str('site.locale')) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . htmlspecialchars($h) . '</title>'
            . '<link rel="stylesheet" href="' . htmlspecialchars($this->renderer->asset('site.css')) . '"><link rel="stylesheet" href="' . htmlspecialchars($this->renderer->stylesheet()) . '">' . $this->parts->head($s) . '</head><body><main class="miolo">' . $html . '</main></body></html>';

        return new Response($doc, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => $this->parts->csp($this->ctx->request, $s), 'Cache-Control' => 'private, max-age=300']);
    }

    private function sign(string $handle, string $when): string
    {
        return bin2hex($this->crypto->mac(Clock::now()->modify($when)->format('Y-m-d') . '|' . $handle, 'componente'));
    }
}
