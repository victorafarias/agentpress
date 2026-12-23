<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Http\Context;
use AgentPress\I18n\Translator;
use AgentPress\Settings\Settings;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use Symfony\Component\HttpFoundation\Response;

/** A moldura de toda página do site: metadados, cabeçalho, rodapé e o que o sistema acrescenta. */
final readonly class Document
{
    public function __construct(private Renderer $renderer, private Head $head, private PageParts $parts, private Settings $settings, private Translator $t, private Context $ctx)
    {
    }

    /**
     * Começa uma página. O que for montado depois é anotado no estado devolvido.
     *
     * @param array<string, mixed>|null $entry
     * @param array<string, mixed>|null $viewer
     */
    public function start(?array $entry, ?array $viewer, bool $preview): PageState
    {
        $s = new PageState($entry, $viewer, $preview);
        $this->renderer->begin($s);

        return $s;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @param array<string, mixed> $meta
     */
    public function html(string $main, ?array $payload, array $meta, PageState $s, string $kind): string
    {
        $body = $this->renderer->template(['layout'], [], $main);
        $extra = $this->parts->end($s, $kind);
        $head = $this->head->html($payload, $meta, $this->renderer->stylesheet(), $this->renderer->asset('site.css'), $this->renderer->asset('site.js'));
        $l = $this->settings->str('site.locale');

        return '<!doctype html><html lang="' . htmlspecialchars($l) . '"><head>' . $head . $this->parts->head($s) . '</head><body class="tipo-' . htmlspecialchars($kind) . '">'
            . '<a class="pular" href="#conteudo">' . htmlspecialchars($this->t->t('ui.skip', [], $l)) . '</a>' . $body . $extra . '</body></html>';
    }

    /**
     * Página do próprio sistema dentro do site: resposta de formulário e área de membros. Nunca entra em cache.
     *
     * @param \Closure(PageState): string $body HTML já seguro
     * @param array<string, mixed>|null $viewer
     */
    public function system(string $title, string $text, \Closure $body, ?array $viewer = null, int $status = 200): Response
    {
        $s = $this->start(null, $viewer, false);
        $s->private = true;
        $main = $this->renderer->template(['system'], ['title' => $title, 'text' => $text], $body($s));
        $html = $this->html($main, null, ['title' => $title, 'path' => $this->ctx->path, 'noindex' => true], $s, 'system');

        return new Response($html, $status, [
            'Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => $this->parts->csp($this->ctx->request, $s), 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex',
        ]);
    }
}
