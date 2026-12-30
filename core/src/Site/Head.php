<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\Types;
use AgentPress\Kernel\Config;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/** Título, descrição, endereço canônico, cartões de redes sociais e dados estruturados. */
final readonly class Head
{
    public function __construct(private Settings $settings, private Config $config, private MediaLibrary $media, private Types $types, private Addresses $addresses)
    {
    }

    /**
     * @param array<string, mixed>|null $payload conteúdo da entrada, ou null em listagens
     * @param array<string, mixed> $o title, description, path, noindex, published_at, updated_at, prev, next, feed
     * @param string $first scripts do sistema que precisam rodar antes dos estilos e do script do site
     */
    public function html(?array $payload, array $o, string $css, string $baseCss, string $script, string $first = ''): string
    {
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
        $p = $payload ?? [];
        // A descrição e a imagem do cartão saem dos campos: os internos ficam de fora.
        $p = isset($p['fields']) ? ['fields' => Types::shown(Data::map($p, 'fields'), $this->types->find(Data::str($p, 'type')) ?? [])] + $p : $p;
        $title = Data::str($p, 'seo.title', Data::str($o, 'title'));
        $path = Data::str($o, 'path', '/');
        $site = $this->settings->str('site.name');
        $full = $path === '/' && Data::str($p, 'seo.title') === '' ? $site . ($this->settings->str('site.description') === '' ? '' : ' | ' . $this->settings->str('site.description')) : ($title === $site ? $site : strtr($this->settings->str('seo.title_pattern'), ['{title}' => $title, '{site}' => $site]));
        if (Data::bool($p, 'seo.title_exact')) {
            // A pessoa quis este título e nada mais: nem o nome do site no fim, nem a frase da página inicial.
            $full = $title;
        }
        $desc = $this->description($p, $o);
        $canonical = Data::str($p, 'seo.canonical');
        $url = $canonical === '' ? $this->config->page($path) : $this->addresses->link(str_starts_with($canonical, '/') ? $this->config->url() . $canonical : $canonical);
        $image = $this->image($p);
        $noindex = Data::bool($o, 'noindex') || Data::bool($p, 'seo.noindex') || !$this->settings->bool('seo.index');
        $out = '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($full) . '</title>';
        $out .= $desc === '' ? '' : '<meta name="description" content="' . $h($desc) . '">';
        $robots = implode(', ', array_keys(array_filter(['noindex' => $noindex, 'nofollow' => Data::bool($p, 'seo.nofollow')])));
        $out .= $robots === '' ? '' : '<meta name="robots" content="' . $robots . '">';
        // Busca, página não encontrada e telas do sistema não têm endereço oficial. Uma página do site tem, mesmo fora dos buscadores.
        $out .= $noindex && $payload === null ? '' : '<link rel="canonical" href="' . $h($url) . '">';
        foreach (['prev', 'next'] as $rel) {
            $out .= Data::str($o, $rel) === '' ? '' : '<link rel="' . $rel . '" href="' . $h($this->config->page(Data::str($o, $rel))) . '">';
        }
        $article = Data::str($p, 'type') === 'post';
        // O texto de quem compartilha pode ser outro. Sem ele, vale o mesmo da busca.
        $social = ['title' => Data::str($p, 'seo.social_title'), 'description' => Data::str($p, 'seo.social_description')];
        $og = [
            'og:type' => $article ? 'article' : 'website', 'og:title' => $social['title'] ?: ($title === '' ? $site : $title), 'og:description' => $social['description'] ?: $desc, 'og:url' => $url, 'og:site_name' => $site,
            'og:locale' => str_replace('-', '_', $this->settings->str('site.locale') === 'en' ? 'en_US' : $this->settings->str('site.locale')),
            'og:image' => $image['url'] ?? '', 'og:image:width' => (string) ($image['width'] ?? ''), 'og:image:height' => (string) ($image['height'] ?? ''), 'og:image:alt' => $image['alt'] ?? '',
            'article:published_time' => $article ? (string) Clock::iso($o['published_at'] ?? null) : '',
        ];
        foreach ($og as $k => $v) {
            $out .= $v === '' ? '' : '<meta property="' . $k . '" content="' . $h($v) . '">';
        }
        $out .= '<meta name="twitter:card" content="' . ($image === null ? 'summary' : 'summary_large_image') . '">';
        foreach ($social as $k => $v) {
            // Sem texto próprio, quem lê estas marcas já usa as de cima.
            $out .= $v === '' ? '' : '<meta name="twitter:' . $k . '" content="' . $h($v) . '">';
        }
        $out .= '<link rel="alternate" type="application/rss+xml" title="' . $h($site) . '" href="' . $h($this->config->url()) . '/feed.xml">';
        $out .= $this->icon();
        $out .= $first . '<link rel="stylesheet" href="' . $h($baseCss) . '"><link rel="stylesheet" href="' . $h($css) . '"><script src="' . $h($script) . '" defer blocking="render"></script>';
        if (!$noindex || Data::bool($p, 'seo.emit_schema_on_noindex')) {
            foreach ($this->data($p, $o, $title, $desc, $url, $image) as $d) {
                $out .= '<script type="application/ld+json">' . Json::encode(['@context' => 'https://schema.org'] + $d, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
            }
        }

        return $out;
    }

    /** O ícone da aba: o que foi escolhido para isso, o logotipo ou a inicial do site. */
    private function icon(): string
    {
        foreach (['site.favicon', 'site.logo'] as $k) {
            $m = $this->media->find($this->settings->str($k));
            if ($m !== null && $m->isImage() && !$m->restricted()) {
                $url = htmlspecialchars($this->media->url($m), ENT_QUOTES);

                // O iPhone só aceita PNG no ícone da tela de início.
                return '<link rel="icon" type="' . htmlspecialchars($m->mime) . '" href="' . $url . '">' . ($m->mime === 'image/png' ? '<link rel="apple-touch-icon" href="' . $url . '">' : '');
            }
        }

        return '<link rel="icon" type="image/svg+xml" href="' . htmlspecialchars($this->config->basePath(), ENT_QUOTES) . '/_ap/icone.svg">';
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $o
     */
    private function description(array $p, array $o): string
    {
        foreach ([Data::str($p, 'seo.description'), Data::str($p, 'fields.summary'), Data::str($o, 'description')] as $d) {
            if (trim($d) !== '') {
                return Text::excerpt($d, 300);
            }
        }

        return Data::str($o, 'path') === '/' ? $this->settings->str('site.description') : '';
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array{url: string, width: int|null, height: int|null, alt: string}|null
     */
    private function image(array $p): ?array
    {
        $ids = [Data::str($p, 'seo.image'), Data::str($p, 'fields.cover')];
        foreach (Data::map($p, 'fields') as $v) {
            $ids[] = Data::toStr(is_array($v) ? ($v[0] ?? '') : $v);
        }
        foreach (Data::maps($p, 'blocks') as $b) {
            $ids[] = Data::str($b, 'props.image');
        }
        $ids[] = $this->settings->str('site.social_image');
        foreach ($ids as $id) {
            $m = $id === '' ? null : $this->media->find($id);
            if ($m !== null && $m->isImage() && !$m->restricted() && $m->mime !== 'image/svg+xml') {
                return ['url' => $this->media->url($m, null, true), 'width' => $m->width, 'height' => $m->height, 'alt' => $m->alt];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $o
     * @param array{url: string, width: int|null, height: int|null, alt: string}|null $image
     *
     * @return list<array<string, mixed>>
     */
    private function data(array $p, array $o, string $title, string $desc, string $url, ?array $image): array
    {
        $clean = static fn (array $a): array => Data::toMap(array_filter($a, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== []));
        $home = $this->config->url() . '/';
        $org = $this->settings->map('seo.organization');
        $orgName = Data::str($org, 'name') === '' ? $this->settings->str('site.name') : Data::str($org, 'name');
        $type = Data::str($org, 'type');
        $out = [];
        if (Data::str($o, 'path') === '/') {
            $out[] = $clean(['@type' => preg_match('/^[A-Z][A-Za-z]{2,40}$/D', $type) === 1 ? $type : 'Organization', '@id' => $home . '#organization', 'name' => $orgName, 'url' => $home, 'telephone' => Data::str($org, 'phone'), 'email' => Data::str($org, 'email'), 'address' => Data::str($org, 'address'), 'image' => $image['url'] ?? '']);
            $out[] = ['@type' => 'WebSite', 'name' => $this->settings->str('site.name'), 'url' => $home, 'inLanguage' => $this->settings->str('site.locale')];
        }
        if ($p !== [] && Data::str($o, 'path') !== '/') {
            $def = $this->types->find(Data::str($p, 'type')) ?? [];
            $kind = Data::str($def, 'schema_org', 'WebPage');
            $kind = preg_match('/^[A-Z][A-Za-z]{2,40}$/D', $kind) === 1 ? $kind : 'WebPage';
            $creative = in_array($kind, ['WebPage', 'BlogPosting', 'Article', 'NewsArticle', 'AboutPage', 'ContactPage'], true);
            $out[] = $clean([
                '@type' => $kind, 'name' => $title, 'headline' => $creative && $kind !== 'WebPage' ? mb_substr($title, 0, 110) : '', 'description' => $desc, 'url' => $url, 'image' => $image['url'] ?? '',
                'datePublished' => $creative ? Clock::iso($o['published_at'] ?? null) : null, 'dateModified' => $creative ? Clock::iso($o['updated_at'] ?? null) : null, 'inLanguage' => $creative ? $this->settings->str('site.locale') : '',
                'author' => $kind === 'BlogPosting' ? ['@type' => 'Organization', 'name' => $orgName, 'url' => $home] : null,
            ]);
            $trail = [['@type' => 'ListItem', 'position' => 1, 'name' => $this->settings->str('site.name'), 'item' => $home]];
            if (Data::str($def, 'archive_path') !== '') {
                $trail[] = ['@type' => 'ListItem', 'position' => 2, 'name' => Data::str($def, 'label_plural'), 'item' => $this->config->page(Data::str($def, 'archive_path'))];
            }
            $trail[] = ['@type' => 'ListItem', 'position' => count($trail) + 1, 'name' => $title, 'item' => $url];
            $out[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $trail];
        }
        $own = Data::maps($p, 'seo.structured_data');
        $faq = [];
        // Uma página tem uma lista de perguntas só: a que foi declarada vale no lugar da que sairia dos blocos.
        foreach (in_array('FAQPage', array_column($own, '@type'), true) ? [] : Data::maps($p, 'blocks') as $b) {
            foreach (Data::str($b, 'component') === 'core/faq' ? Data::maps($b, 'props.items') : [] as $i) {
                $faq[] = ['@type' => 'Question', 'name' => Data::str($i, 'question'), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(html_entity_decode(strip_tags(Data::str($i, 'answer')), ENT_QUOTES | ENT_HTML5))]];
            }
        }
        if ($faq !== []) {
            $out[] = ['@type' => 'FAQPage', 'mainEntity' => $faq];
        }

        return [...$out, ...$own];
    }
}
