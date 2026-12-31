<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;

/**
 * O link que leva quem usa teclado ou leitor de tela direto ao conteúdo (WCAG 2.4.1). A página tem um: o do sistema
 * ou, sem cabeçalho, o de um componente que declara trazer o seu.
 */
final readonly class SkipLink
{
    public const CAPABILITY = 'skip-link';
    public const HOW = '"skip-link" needs the first link or button of the component to be a link to a part of it that comes later, such as <a class="pular" href="#{{ block.id }}-start">Skip to content</a> and then <div id="{{ block.id }}-start" tabindex="-1">';
    /** Onde a tecla Tab para. */
    private const STOP = '/<(?:a\s[^>]*\bhref\s*=|button\b|input\b(?![^>]*\btype\s*=\s*["\']?hidden)|select\b|textarea\b|summary\b|iframe\b|(?:audio|video)\b[^>]*\scontrols\b|[a-z][a-z0-9-]*\s[^>]*\btabindex\s*=\s*["\']?\d)[^>]*>/i';
    private const TEXT = '/\b(?:ir|pule|pular|salte|saltar|avançar|skip|jump|go)\b.{0,30}\b(?:conte[úu]do|principal|contenido|content|main)\b/iu';

    public function __construct(private Components $components)
    {
    }

    /** @param array<string, mixed> $component */
    public static function declared(array $component): bool
    {
        return in_array(self::CAPABILITY, Data::strings($component, 'capabilities'), true);
    }

    /**
     * O primeiro ponto em que a tecla Tab para é um link para algo que vem depois dele?
     *
     * @param string $mark o que o elemento precisa ter, para ser de um componente certo
     */
    public static function leads(string $html, string $mark = ''): bool
    {
        // O que está em template não aparece, e um sinal de maior dentro do Twig não fecha a marca.
        $html = (string) preg_replace(['/<!--.*?-->/s', '#<template\b.*?</template>#si', '/\{#.*?#\}/s'], '', $html);
        $html = (string) preg_replace_callback('/\{[{%].*?[%}]\}/s', static fn (array $m): string => str_replace(['<', '>', '"', "'"], '', $m[0]), $html);
        if (preg_match(self::STOP, $html, $m, PREG_OFFSET_CAPTURE) !== 1 || ($mark !== '' && !str_contains($m[0][0], $mark))) {
            return false;
        }
        if (preg_match('/^<a\s(?:[^>]*\s)?href\s*=\s*(["\'])#([^"\']+)\1/i', $m[0][0], $to) !== 1) {
            return false;
        }

        // Um destino que envolve o link devolveria a pessoa a ele na próxima tecla Tab.
        return preg_match('/<[^>]*\sid\s*=\s*(["\'])' . preg_quote($to[2], '/') . '\1/i', substr($html, $m[0][1] + strlen($m[0][0]))) === 1;
    }

    /**
     * Um componente da página traz o link que vale no lugar do link do sistema?
     *
     * @param list<string> $components os que apareceram na página
     *
     * @return array{bool, list<string>} e os que declararam, mas põem um link a mais
     */
    public function on(string $body, array $components, bool $header): array
    {
        $asked = array_values(array_filter($components, fn (string $h): bool => self::declared($this->components->find($h) ?? [])));
        foreach ($header ? [] : $asked as $h) {
            if (self::leads($body, CssScope::mark(Components::id($h)))) {
                return [true, array_values(array_diff($asked, [$h]))];
            }
        }

        return [false, $asked];
    }

    /**
     * Componentes que põem na página um segundo link desses, além do que ela já tem.
     *
     * @param array<string, mixed> $payload entrada
     *
     * @return list<string>
     */
    public function repeated(array $payload): array
    {
        $out = [];
        $bare = Data::bool($payload, 'canvas_mode') || Data::bool($payload, 'hide_header');
        $this->blocks(Data::maps($payload, 'blocks'), $bare, $out);

        return array_values(array_unique($out));
    }

    /**
     * @param array<array-key, array<string, mixed>> $blocks
     * @param bool $first o primeiro bloco da lista abre a página
     * @param list<string> $out
     */
    private function blocks(array $blocks, bool $first, array &$out): void
    {
        foreach ($blocks as $b) {
            $h = Data::str($b, 'component');
            $c = str_starts_with($h, 'core/') ? [] : $this->components->find($h) ?? [];
            if (self::declared($c) ? !$first : self::brings($c, Data::map($b, 'props'))) {
                $out[] = $h;
            }
            $this->blocks(Data::maps($b, 'children'), $first, $out);
            $first = false;
        }
    }

    /**
     * Sem declaração, só dá para reconhecer pelo que está escrito: um link para dentro da página, com o texto ou a classe de costume.
     *
     * @param array<string, mixed> $component
     * @param array<string, mixed> $props
     */
    private static function brings(array $component, array $props): bool
    {
        preg_match_all('#<a\s([^>]*\bhref\s*=\s*["\']\#[^>]*)>(.*?)</a>#si', Data::str($component, 'template'), $links, PREG_SET_ORDER);
        foreach ($links as [, $attributes, $text]) {
            $text = (string) preg_replace_callback('/\{\{\s*props\.([a-z0-9_]+).*?\}\}/s', static fn (array $m): string => Data::str($props, $m[1], Data::str($component, 'schema.properties.' . $m[1] . '.default')), $text);
            if (preg_match('/\bclass\s*=\s*["\'][^"\']*(?:\bskip|\bpular)/i', $attributes) === 1 || preg_match(self::TEXT, strip_tags($text)) === 1) {
                return true;
            }
        }

        return false;
    }
}
