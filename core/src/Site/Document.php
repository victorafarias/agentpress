<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\Entries;
use AgentPress\Content\ObjectStore;
use AgentPress\Http\Context;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\Frame;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use AgentPress\Theme\SkipLink;
use AgentPress\Theme\Themes;
use Symfony\Component\HttpFoundation\Response;

/** A moldura de toda página do site: metadados, cabeçalho, rodapé e o que o sistema acrescenta. */
final readonly class Document
{
    public function __construct(private Renderer $renderer, private Head $head, private PageParts $parts, private Settings $settings, private Translator $t, private Context $ctx, private Entries $entries, private ObjectStore $store, private Config $config, private Addresses $addresses, private Themes $themes, private SkipLink $skip)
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
        // Sem cabeçalho e sem rodapé não sobra moldura: nem um layout próprio do site tem o que mostrar.
        $body = $s->header || $s->footer ? $this->renderer->template(['layout'], ['show_header' => $s->header, 'show_footer' => $s->footer], $main) : '<main id="conteudo" tabindex="-1">' . $main . '</main>';
        $theme = $this->themes->current();
        [$body, $stuck, $found] = $s->header ? Frame::header($body, Data::str($theme, 'shape.header_position'), Frame::own($theme, $s, 'header_position')) : [$body, '', true];
        if (!$found) {
            $s->errors[] = 'layout: header_position keeps the header on the screen, and there is no <header> before <main>. Use one, or put data-topo in the element that should stay';
        }
        $body = $this->addresses->html($body . $this->parts->end($s, $kind, $body));
        $head = $this->head->html($payload, $meta, $this->renderer->stylesheet(), $this->renderer->asset('site.css'), $this->renderer->asset('site.js'), $this->parts->first($s));
        $l = $this->settings->str('site.locale');
        $variant = $this->renderer->variant();

        return '<!doctype html><html lang="' . htmlspecialchars($l) . '"' . ($variant === '' ? '' : ' data-theme="' . htmlspecialchars($variant) . '"')
            // A página começa no alto. O script tira a segunda marca quando ela rola.
            . ($stuck === '' ? '' : ' data-cabecalho="' . $stuck . '" data-no-alto') . '><head>' . $head . $this->parts->head($s) . '</head><body class="tipo-' . htmlspecialchars($kind) . '">'
            . ($this->skips($body, $s) ? '' : '<a class="pular" href="#conteudo">' . htmlspecialchars($this->t->t('ui.skip', [], $l)) . '</a>') . $body . '</body></html>';
    }

    /**
     * A página já traz o link para pular ao conteúdo? Com o cabeçalho à vista, o do sistema fica: é ele que o pula.
     * Na dúvida também fica, porque dois links incomodam e nenhum tranca quem usa teclado.
     */
    private function skips(string $body, PageState $s): bool
    {
        [$own, $extra] = $this->skip->on($body, array_keys($s->components), $s->header);
        foreach ($extra as $h) {
            $s->errors[] = $h . ': this page has two links to skip to the content. The one of the system stays because the page shows the header, or because the component is not the first thing the Tab key reaches';
        }

        return $own;
    }

    /**
     * Página do próprio sistema dentro do site: resposta de formulário e área de membros. Nunca entra em cache.
     *
     * @param \Closure(PageState): string $body HTML já seguro
     * @param array<string, mixed>|null $viewer
     * @param string $look endereço de uma página do site: a resposta sai com as cores e a moldura dela
     */
    public function system(string $title, string $text, \Closure $body, ?array $viewer = null, int $status = 200, string $look = ''): Response
    {
        $s = $this->start(null, $viewer, false);
        $s->look($this->lookOf($look));
        $s->private = true;
        // O corpo é montado antes do modelo, e um bloco dele pode perguntar como o cabeçalho fica nesta página.
        $s->templates = ['system'];
        $main = $this->renderer->template(['system'], ['title' => $title, 'text' => $text], $body($s));
        $html = $this->html($main, null, ['title' => $title, 'path' => $this->ctx->path, 'noindex' => true], $s, 'system');

        return new Response($html, $status, [
            'Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => $this->parts->csp($this->ctx->request, $s), 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** @return array<string, mixed> só o que decide a aparência, e só de página pública no ar */
    private function lookOf(string $path): array
    {
        if ($path === '') {
            return [];
        }
        $base = $this->config->basePath();
        $path = Text::path($base !== '' && str_starts_with($path, $base . '/') ? substr($path, strlen($base)) : $path);
        $o = !Text::validPath($path) ? null : $this->entries->byPath($path);
        $r = $o === null ? null : $this->store->visible($o);

        return $r === null || $r->operation !== 'upsert' || Data::str($r->payload, 'visibility') === 'members' ? [] : array_intersect_key($r->payload, ['theme_variant' => 1, 'page_style' => 1, 'hide_header' => 1, 'hide_footer' => 1, 'canvas_mode' => 1]);
    }
}
