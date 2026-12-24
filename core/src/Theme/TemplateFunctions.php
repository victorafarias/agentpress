<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\EntrySearch;
use AgentPress\Content\Menus;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Types;
use AgentPress\Forms\FormRenderer;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\Media;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use Twig\Markup;

/**
 * As funções que um template de site pode chamar. Recebem e devolvem só dados simples ou HTML já seguro,
 * e anotam em PageState do que a página passou a depender.
 */
final class TemplateFunctions
{
    private const ICONS = [
        'arrow' => '<path d="M4 12h15M13 6l6 6-6 6"/>', 'check' => '<path d="M5 13l4.5 4.5L19 7"/>', 'close' => '<path d="M6 6l12 12M18 6L6 18"/>', 'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M15.5 15.5L20 20"/>', 'phone' => '<path d="M6 4h3l1.5 4-2 1.5a11 11 0 005 5l1.5-2 4 1.5v3a2 2 0 01-2 2A15 15 0 014 6a2 2 0 012-2z"/>', 'mail' => '<rect x="3.5" y="5.5" width="17" height="13" rx="1.5"/><path d="M4 7l8 6 8-6"/>',
        'pin' => '<path d="M12 21c4-5 6.5-8 6.5-11.5a6.5 6.5 0 10-13 0C5.5 13 8 16 12 21z"/><circle cx="12" cy="9.5" r="2.3"/>', 'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.5V12l3 2"/>', 'calendar' => '<rect x="4" y="5.5" width="16" height="14" rx="1.5"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
        'star' => '<path d="M12 4l2.4 5 5.6.7-4.1 3.8 1.1 5.5-5-2.8-5 2.8 1.1-5.5L4 9.7 9.6 9z"/>', 'play' => '<path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/>', 'user' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.8-4 3.5-6 7-6s6.2 2 7 6"/>', 'lock' => '<rect x="5.5" y="10.5" width="13" height="9" rx="1.5"/><path d="M8.5 10.5V8a3.5 3.5 0 017 0v2.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>', 'heart' => '<path d="M12 20s-7.5-4.6-7.5-10A4.2 4.2 0 0112 7.6 4.2 4.2 0 0119.5 10c0 5.4-7.5 10-7.5 10z"/>', 'external' => '<path d="M13 5h6v6M19 5l-8 8M10 6H6v12h12v-4"/>',
    ];

    public PageState $state;
    /** @var \Closure(): string|null monta os blocos de dentro do bloco atual */
    public ?\Closure $inner = null;
    /** Miolo já montado, para o modelo de moldura. */
    public string $body = '';

    public function __construct(
        private readonly MediaLibrary $media,
        private readonly HtmlCleaner $html,
        private readonly EntrySearch $search,
        private readonly Types $types,
        private readonly Menus $menus,
        private readonly ObjectStore $store,
        private readonly Settings $settings,
        private readonly Config $config,
        private readonly Translator $t,
        private readonly FormRenderer $forms,
    ) {
        $this->state = new PageState();
    }

    private function locale(): string
    {
        return $this->settings->str('site.locale');
    }

    /** @param array<string, mixed> $o class, sizes, width, alt, eager, ratio */
    public function image(mixed $id, array $o = []): Markup
    {
        if ($id === Components::EXAMPLE_IMAGE && $this->state->preview) {
            return new Markup('<img src="' . htmlspecialchars($this->config->basePath()) . '/assets/exemplo.svg" width="1200" height="800" alt="" loading="lazy">', 'UTF-8');
        }
        $m = $this->find($id);

        return new Markup($m === null || !$m->isImage() ? '' : $this->img($m, $o), 'UTF-8');
    }

    /** @param array<string, mixed> $o */
    private function img(Media $m, array $o): string
    {
        $set = [];
        foreach ($m->variants as $v) {
            $set[] = $this->media->url($m, $v['path']) . ' ' . $v['width'] . 'w';
        }
        if ($set !== [] && $m->width !== null) {
            $set[] = $this->media->url($m) . ' ' . $m->width . 'w';
        }
        $eager = Data::bool($o, 'eager');
        $class = trim((string) preg_replace('/[^\w -]/', '', Data::str($o, 'class')));
        if ($m->focal !== []) {
            $f = 'foco-' . Data::int($m->focal, 'x', 50) . '-' . Data::int($m->focal, 'y', 50);
            $this->state->focal[$f] = true;
            $class = trim($class . ' ' . $f);
        }
        $a = [
            'src' => $this->media->url($m), 'srcset' => implode(', ', $set), 'sizes' => $set === [] ? '' : Data::str($o, 'sizes', '100vw'),
            'width' => $m->width === null ? '' : (string) $m->width, 'height' => $m->height === null ? '' : (string) $m->height, 'class' => $class,
            'loading' => $eager ? '' : 'lazy', 'decoding' => 'async', 'fetchpriority' => $eager ? 'high' : '',
        ];
        $out = '<img alt="' . htmlspecialchars(array_key_exists('alt', $o) ? Data::str($o, 'alt') : $m->alt) . '"';
        foreach ($a as $k => $v) {
            $out .= $v === '' ? '' : ' ' . $k . '="' . htmlspecialchars($v) . '"';
        }

        return $out . '>';
    }

    public function imageUrl(mixed $id, bool $absolute = false): string
    {
        $m = $this->find($id);

        return $m === null ? '' : $this->media->url($m, null, $absolute);
    }

    private function find(mixed $id): ?Media
    {
        $m = is_string($id) ? $this->media->find($id) : null;
        if ($m !== null) {
            $this->state->tag('media:' . $m->publicId);
            if ($m->restricted()) {
                $this->state->private = true;
            }
        }

        return $m;
    }

    public function rich(mixed $html): Markup
    {
        return new Markup(is_string($html) && $html !== '' ? $this->based($this->html->clean($html)) : '', 'UTF-8');
    }

    /** Usada pelo bloco de HTML livre. */
    public function free(string $html): string
    {
        return $this->based($this->html->free($html));
    }

    /** Em subpasta, os endereços internos escritos no conteúdo ganham o prefixo. */
    private function based(string $html): string
    {
        $base = $this->config->basePath();

        return $base === '' ? $html : (string) preg_replace('~\b(href|src|poster)="/(?!/)~', '$1="' . $base . '/', $html);
    }

    public function link(mixed $href): string
    {
        $h = is_string($href) ? trim($href) : '';
        if (!HtmlCleaner::safeLink($h)) {
            return '';
        }

        return $h[0] === '/' ? $this->config->basePath() . $h : $h;
    }

    public function children(): Markup
    {
        return new Markup($this->inner === null ? '' : ($this->inner)(), 'UTF-8');
    }

    public function content(): Markup
    {
        return new Markup($this->body, 'UTF-8');
    }

    public function icon(mixed $name): Markup
    {
        $p = is_string($name) ? self::ICONS[$name] ?? '' : '';

        return new Markup($p === '' ? '' : '<svg class="icone" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>', 'UTF-8');
    }

    /** Vídeo por clique: antes disso, nada é pedido ao YouTube ou ao Vimeo. */
    public function embed(mixed $url, mixed $title = ''): Markup
    {
        $url = is_string($url) ? trim($url) : '';
        $title = is_string($title) ? $title : '';
        $src = null;
        if (preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([\w-]{11})~', $url, $m) === 1) {
            $src = 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0';
            $this->state->frames['https://www.youtube-nocookie.com'] = true;
        } elseif (preg_match('~^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m) === 1) {
            $src = 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1';
            $this->state->frames['https://player.vimeo.com'] = true;
        }
        if ($src === null) {
            return new Markup('', 'UTF-8');
        }
        $this->state->needsScript = true;

        return new Markup('<a class="video-abrir" href="' . htmlspecialchars($url) . '" data-quadro="' . htmlspecialchars($src) . '" data-titulo="' . htmlspecialchars($title) . '" rel="noopener">' . $this->icon('play') . '<span>' . htmlspecialchars($this->t->t('site.play', ['title' => $title], $this->locale())) . '</span></a>', 'UTF-8');
    }

    /** Endereço em um mapa, sempre como link. O mapa interativo só abre depois do aceite de cookies de terceiros. */
    public function map(mixed $address, mixed $label = ''): Markup
    {
        $q = is_string($address) ? trim($address) : '';
        if ($q === '') {
            return new Markup('', 'UTF-8');
        }
        $this->state->frames['https://www.google.com'] = true;
        $this->state->needsScript = true;
        $label = is_string($label) && $label !== '' ? $label : $this->t->t('site.open_map', [], $this->locale());

        return new Markup(
            '<div class="mapa"><a class="mapa-link" href="https://www.google.com/maps/search/?api=1&amp;query=' . rawurlencode($q) . '" rel="noopener">' . $this->icon('pin') . '<span>' . htmlspecialchars($label) . '</span></a>'
            . '<button class="mapa-abrir" type="button" hidden data-consentimento="marketing" data-quadro="https://www.google.com/maps?output=embed&amp;q=' . rawurlencode($q) . '" data-titulo="' . htmlspecialchars($q) . '">' . htmlspecialchars($this->t->t('site.show_map', [], $this->locale())) . '</button></div>',
            'UTF-8',
        );
    }

    public function form(mixed $handle): Markup
    {
        return new Markup(is_string($handle) ? $this->forms->render($handle, $this->state) : '', 'UTF-8');
    }

    /**
     * Texto fixo do tema, no idioma do site.
     *
     * @param array<array-key, mixed> $params
     */
    public function text(mixed $key, array $params = []): string
    {
        $p = [];
        foreach ($params as $k => $v) {
            $p[(string) $k] = Data::toStr($v);
        }

        return is_string($key) && preg_match('/^[a-z_]+$/D', $key) === 1 ? $this->t->t('site.' . $key, $p, $this->locale()) : '';
    }

    /**
     * Lista entradas publicadas e públicas.
     *
     * @param array<string, mixed> $q type, sort, direction, limit, page, filters, terms, exclude
     *
     * @return list<array<string, mixed>>
     */
    public function entries(array $q): array
    {
        return $this->listing($q)['items'];
    }

    /**
     * @param array<string, mixed> $q
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listing(array $q): array
    {
        $type = Data::str($q, 'type');
        $def = $this->types->find($type);
        if ($def === null) {
            return ['items' => [], 'total' => 0];
        }
        $this->state->tag('list:' . $type, 'content_type:' . $type);
        $sort = Data::str($q, 'sort');
        $limit = max(1, min(60, Data::int($q, 'limit', 12)));
        $find = ['type' => $type, 'statuses' => ['published'], 'visibility' => 'public', 'filters' => Data::map($q, 'filters'), 'terms' => Data::map($q, 'terms'), 'exclude' => Data::strings($q, 'exclude'), 'query' => Data::str($q, 'query')];
        if ($sort !== '') {
            $find['sort'] = ['by' => $sort, 'direction' => Data::str($q, 'direction', 'asc')];
        }
        try {
            $r = $this->search->find($find, $limit, (max(1, Data::int($q, 'page', 1)) - 1) * $limit);
        } catch (ToolError $e) {
            $this->state->errors[] = 'entries(): ' . $e->getMessage();

            return ['items' => [], 'total' => 0];
        }

        return ['items' => $this->summaries($r['rows'], $def), 'total' => $r['total']];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $def
     *
     * @return list<array<string, mixed>>
     */
    private function summaries(array $rows, array $def): array
    {
        if ($rows === []) {
            return [];
        }
        $payloads = [];
        $ids = array_map(static fn (array $r): int => Data::int($r, 'published_revision_id'), $rows);
        foreach ($this->store->overlayId() === null ? $this->store->payloads($ids) : [] as $r) {
            $payloads[Data::int($r, 'object_id')] = Json::map($r['payload']);
        }
        $out = [];
        foreach ($rows as $r) {
            $id = Data::int($r, 'id');
            $p = $payloads[$id] ?? null;
            if ($p === null) {
                $o = $this->store->byId($id);
                $rev = $o === null ? null : $this->store->visible($o);
                if ($rev === null || $rev->operation !== 'upsert') {
                    continue;
                }
                $p = $rev->payload;
            }
            if (Data::str($p, 'visibility') === 'members') {
                // Na prévia, o índice ainda diz "público" e o pacote já a restringe: vale o pacote.
                continue;
            }
            $out[] = $this->summary(Data::str($r, 'public_id'), $p, $def, Data::strOrNull($r, 'published_at'));
        }

        return $out;
    }

    /**
     * Uma entrada como o template a vê.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $def
     *
     * @return array<string, mixed>
     */
    public function summary(string $id, array $p, array $def, ?string $publishedAt): array
    {
        $values = Data::map($p, 'fields');
        [$summary, $from] = $this->brief($values, $def, Data::str($p, 'seo.description'));
        $details = [];
        foreach (Types::fields($def) as $name => $f) {
            $v = $values[$name] ?? null;
            if ($v === null || $name === $from || in_array($f['type'], ['image', 'rich_text', 'long_text'], true)) {
                continue;
            }
            $details[] = ['name' => $name, 'label' => Data::str($f, 'label'), 'value' => $this->display($v, $f), 'raw' => $v];
        }
        $cover = '';
        foreach (['cover', 'image', 'photo', 'foto', 'capa', 'imagem'] as $k) {
            $cover = $cover !== '' ? $cover : Data::toStr(is_array($values[$k] ?? null) ? ($values[$k][0] ?? '') : ($values[$k] ?? ''));
        }
        foreach ($cover === '' ? Types::fields($def) : [] as $name => $f) {
            if ($f['type'] === 'image' && isset($values[$name])) {
                $cover = Data::toStr(is_array($values[$name]) ? ($values[$name][0] ?? '') : $values[$name]);
                break;
            }
        }

        return [
            'id' => $id, 'title' => Data::str($p, 'title'), 'url' => $this->link(Data::str($p, 'path')), 'path' => Data::str($p, 'path'), 'type' => Data::str($p, 'type'), 'type_label' => Data::str($def, 'label'),
            'fields' => $values, 'details' => $details, 'cover' => $cover, 'summary' => $summary, 'published_at' => $publishedAt === null ? null : Clock::iso($publishedAt), 'restricted' => Data::str($p, 'visibility') === 'members',
        ];
    }

    /** @param array<string, mixed> $f */
    private function measure(float $n, array $f): string
    {
        $unit = Data::str($f, 'unit');
        $decimals = Data::int($f, 'decimals');
        // Sem unidade e com quatro algarismos, quase sempre é um ano: "1.990" estaria errado.
        if ($unit === '' && $decimals === 0 && $n >= 1000 && $n < 10000) {
            return (string) (int) $n;
        }

        return $this->unit(Formatter::number($n, $this->locale(), $decimals), $unit);
    }

    /**
     * Uma frase sobre o item: o campo de resumo, a descrição para buscadores ou o primeiro texto que houver.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $def
     *
     * @return array{string, string} texto e campo de onde veio, para não aparecer duas vezes
     */
    private function brief(array $values, array $def, string $seo): array
    {
        foreach (['summary', 'resumo', 'description', 'descricao'] as $k) {
            if (is_string($values[$k] ?? null) && $values[$k] !== '') {
                return [Text::excerpt($values[$k], 180), $k];
            }
        }
        if ($seo !== '') {
            return [$seo, ''];
        }
        foreach ([['long_text', 'rich_text'], ['text']] as $kinds) {
            foreach (Types::fields($def) as $name => $f) {
                if (in_array($f['type'], $kinds, true) && Data::str($values, $name) !== '') {
                    return [Text::excerpt(Data::str($values, $name), 180), $name];
                }
            }
        }

        return ['', ''];
    }

    /** @param array<string, mixed> $f */
    private function display(mixed $v, array $f): string
    {
        if (is_array($v)) {
            return implode(', ', array_map(fn (mixed $one): string => $this->display($one, $f), $v));
        }

        return match ($f['type']) {
            'number' => $this->measure((float) Data::toStr($v, '0'), $f),
            'boolean' => $this->t->t($v === true ? 'site.yes' : 'site.no', [], $this->locale()),
            'date' => Formatter::date(Data::toStr($v) . ' 00:00:00', $this->locale(), 'UTC', 'long'),
            'datetime' => $this->date($v, 'datetime'),
            'relation' => $this->titleOf(Data::toStr($v)),
            default => Data::toStr($v),
        };
    }

    /** Moeda vem antes do número; as outras unidades, depois. */
    private function unit(string $n, string $unit): string
    {
        return $unit === '' ? $n : (preg_match('/^(R\$|US\$|\$|€|£)$/uD', $unit) === 1 ? $unit . ' ' . $n : $n . ' ' . $unit);
    }

    private function titleOf(string $id): string
    {
        $o = $this->store->find($id);
        $r = $o === null ? null : $this->store->visible($o);
        $this->state->tag('entry:' . $id);

        return $r === null || $r->operation !== 'upsert' ? '' : Data::str($r->payload, 'title');
    }

    /** @return array<string, mixed>|null uma entrada pelo id, se estiver no ar e for pública */
    public function entry(mixed $id): ?array
    {
        $o = is_string($id) ? $this->store->find($id) : null;
        $r = $o === null || $o->kind !== 'entry' ? null : $this->store->visible($o);
        if ($o === null || $r === null || $r->operation !== 'upsert' || Data::str($r->payload, 'visibility') === 'members') {
            return null;
        }
        $this->state->tag('entry:' . $o->publicId);
        $def = $this->types->find(Data::str($r->payload, 'type'));

        return $def === null ? null : $this->summary($o->publicId, $r->payload, $def, null);
    }

    /** @return list<array<string, mixed>> */
    public function menu(mixed $handle): array
    {
        if (!is_string($handle) || $handle === '') {
            return [];
        }
        $this->state->tag('menu:' . $handle);
        $fix = function (array $items) use (&$fix): array {
            $out = [];
            foreach ($items as $i) {
                $i = Data::toMap($i);
                if (Data::str($i, 'entry') !== '') {
                    $this->state->tag('entry:' . Data::str($i, 'entry'));
                }
                $href = $this->link(Data::str($i, 'href'));
                $out[] = ['label' => Data::str($i, 'label'), 'href' => $href, 'current' => $this->state->entry !== null && Data::str($i, 'entry') === Data::str($this->state->entry, 'id'), 'children' => $fix(Data::list($i, 'children'))];
            }

            return $out;
        };

        return array_values(array_map(Data::toMap(...), $fix($this->menus->resolve($handle))));
    }

    /** @return array<string, mixed>|null quem está conectado na área de membros */
    public function member(): ?array
    {
        $this->state->private = true;

        return $this->state->member;
    }

    public function date(mixed $v, mixed $style = 'long'): string
    {
        $v = Data::toStr($v);
        $style = in_array($style, ['day', 'date', 'long', 'datetime', 'iso'], true) ? $style : 'long';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) === 1) {
            return $style === 'iso' ? $v : Formatter::date($v . ' 00:00:00', $this->locale(), 'UTC', $style === 'datetime' ? 'long' : $style);
        }
        try {
            $d = new \DateTimeImmutable($v === '' ? 'invalid' : $v, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return '';
        }

        return $style === 'iso' ? $d->format('Y-m-d\TH:i:s\Z') : Formatter::date($d, $this->locale(), $this->settings->str('site.timezone'), $style);
    }

    public function number(mixed $v, mixed $decimals = 0): string
    {
        return is_numeric($v) ? Formatter::number($v + 0, $this->locale(), Data::toInt($decimals)) : '';
    }

    public function excerpt(mixed $v, mixed $max = 160): string
    {
        return Text::excerpt(Data::toStr($v), max(20, min(1000, Data::toInt($max, 160))));
    }

    public function slug(mixed $v): string
    {
        return Text::slug(Data::toStr($v));
    }
}
