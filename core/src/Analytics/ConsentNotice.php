<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Color;
use AgentPress\Theme\Themes;

/**
 * O que o dono do site escolhe no aviso de cookies: textos, rótulos, lugar na tela e cores.
 * As regras da escolha não mudam aqui: os botões têm sempre o mesmo peso, e as categorias opcionais começam desmarcadas.
 */
final class ConsentNotice
{
    public const TEXT = ['title' => '', 'description' => '', 'categories' => ['statistics' => '', 'marketing' => ''], 'policy_link_label' => ''];
    public const LABELS = ['accept_all' => '', 'reject_all' => '', 'customize' => '', 'save' => ''];
    public const COLORS = ['background' => '', 'text' => '', 'muted' => '', 'border' => '', 'button_bg' => '', 'button_text' => '', 'accent' => ''];
    public const LAYOUTS = ['bar', 'card_bottom_right', 'card_bottom_left', 'modal_center'];
    public const SURFACES = ['auto', 'light', 'dark', 'custom'];
    private const LIMITS = ['title' => 120, 'description' => 1200, 'policy_link_label' => 80];
    private const MIN = 4.5;
    /** Quando o tema não tem um esquema do lado pedido. */
    private const NEUTRAL = [
        'light' => ['background' => '#ffffff', 'surface' => '#f2f2f3', 'text' => '#1b1c1f', 'text_soft' => '#55575d', 'line' => '#d9dadd', 'link' => '#1b1c1f'],
        'dark' => ['background' => '#17191d', 'surface' => '#23262b', 'text' => '#f4f5f6', 'text_soft' => '#b9bcc2', 'line' => '#3a3e45', 'link' => '#f4f5f6'],
    ];

    /**
     * O texto guardado, no formato de hoje. Até a 0.9.3 ele era só a descrição.
     *
     * @return array{title: string, description: string, categories: array{statistics: string, marketing: string}, policy_link_label: string}
     */
    public static function text(mixed $stored): array
    {
        $t = is_array($stored) ? Data::toMap($stored) : ['description' => Data::toStr($stored)];

        return [
            'title' => Data::str($t, 'title'), 'description' => Data::str($t, 'description'),
            'categories' => ['statistics' => Data::str($t, 'categories.statistics'), 'marketing' => Data::str($t, 'categories.marketing')], 'policy_link_label' => Data::str($t, 'policy_link_label'),
        ];
    }

    /**
     * Confere um texto novo. Um texto simples muda só a descrição; um objeto muda as partes que traz, e "" volta ao texto do sistema.
     *
     * @return array{bool, mixed} se serve, e o valor ou o problema
     */
    public static function readText(mixed $given, mixed $stored): array
    {
        $now = self::text($stored);
        if (is_string($given)) {
            return [true, ['description' => Text::clean($given, self::LIMITS['description'])] + $now];
        }
        if ($given === null) {
            return [true, self::TEXT];
        }
        $in = is_array($given) && ($given === [] || !array_is_list($given)) ? Data::toMap($given) : null;
        $categories = $in === null ? [] : Data::map($in, 'categories');
        if ($in === null || array_diff_key($in, self::TEXT) !== [] || array_diff_key($categories, self::TEXT['categories']) !== []) {
            return [false, 'use {"title", "description", "categories": {"statistics", "marketing"}, "policy_link_label"}, all optional'];
        }
        if (array_filter([...array_values(array_diff_key($in, ['categories' => 1])), ...array_values($categories)], static fn (mixed $v): bool => $v !== null && !is_string($v)) !== [] || (isset($in['categories']) && !is_array($in['categories']))) {
            return [false, 'every part is text'];
        }
        foreach (self::LIMITS as $k => $max) {
            if (array_key_exists($k, $in)) {
                $now[$k] = Text::clean(Data::str($in, $k), $max);
            }
        }
        foreach ($categories as $k => $v) {
            $now['categories'][$k] = Text::clean(Data::toStr($v), 400);
        }

        return [true, $now];
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return array{bool, mixed}
     */
    public static function readLabels(mixed $given, array $stored): array
    {
        $in = $given === null ? self::LABELS : (is_array($given) ? Data::toMap($given) : null);
        if ($in === null || array_diff_key($in, self::LABELS) !== [] || array_filter($in, static fn (mixed $v): bool => $v !== null && !is_string($v)) !== []) {
            return [false, 'use {"accept_all", "reject_all", "customize", "save"}, all optional texts'];
        }
        $out = array_map(static fn (mixed $v): string => Text::clean(Data::toStr($v), 40), array_replace(self::LABELS, array_intersect_key($stored, self::LABELS), $in));
        $used = array_map(mb_strtolower(...), array_filter(array_intersect_key($out, ['accept_all' => 1, 'reject_all' => 1, 'customize' => 1])));

        // Dois botões com o mesmo nome deixariam a pessoa aceitar achando que recusou.
        return count(array_unique($used)) === count($used) ? [true, $out] : [false, 'accept_all, reject_all and customize must be different from each other'];
    }

    /**
     * @param array<string, mixed> $stored
     *
     * @return array{bool, mixed}
     */
    public static function readColors(mixed $given, array $stored): array
    {
        $in = $given === null || $given === [] ? self::COLORS : (is_array($given) ? Data::toMap($given) : null);
        if ($in === null || array_diff_key($in, self::COLORS) !== []) {
            return [false, 'use {' . implode(', ', array_map(static fn (string $k): string => '"' . $k . '"', array_keys(self::COLORS))) . '}, all optional, each one #rrggbb'];
        }
        $out = array_replace(self::COLORS, array_intersect_key($stored, self::COLORS));
        foreach ($in as $k => $v) {
            $c = $v === null || $v === '' ? '' : (is_string($v) && str_starts_with(trim($v), '#') ? Color::normalize($v) : null);
            if ($c === null) {
                return [false, "$k: use #rrggbb, or \"\" for the color of the page"];
            }
            $out[$k] = $c;
        }

        return [true, $out];
    }

    /**
     * Pares de cor que não se leem, em qualquer esquema em que o aviso possa aparecer.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $colors
     *
     * @return list<array<string, mixed>>
     */
    public static function problems(array $theme, string $surface, array $colors): array
    {
        $colors = array_filter($colors, static fn (mixed $v): bool => $v !== '');
        if ($surface === 'custom' && !isset($colors['background'], $colors['text'])) {
            return [['field' => 'consent.colors', 'problem' => 'consent.surface "custom" needs at least background and text']];
        }
        $out = [];
        $bases = $surface === 'auto' ? array_map(static fn (string $v): array => Themes::pageColors($theme, $v), ['', ...array_map(strval(...), array_keys(Data::map($theme, 'variants')))]) : [self::base($theme, $surface, '', [])];
        foreach ($colors === [] ? [] : $bases as $base) {
            foreach (self::bad(self::palette($base, $colors)) as [$front, $back, $ratio, $near]) {
                $out["$front/$back"] ??= ['field' => 'consent.colors.' . $front, 'problem' => "hard to read over $back (contrast " . round($ratio, 2) . ', needs ' . self::MIN . "). The nearest that works: $near" . ($surface === 'auto' ? '. With surface "auto", the notice also takes the colors of each page: set both colors of the pair, or use surface "custom"' : '')];
            }
        }

        return array_values($out);
    }

    /**
     * As cores de partida: as da página, as do esquema do tema que é claro ou escuro, ou nenhuma.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $style fundo escolhido só para a página
     *
     * @return array<string, mixed>
     */
    private static function base(array $theme, string $surface, string $variant, array $style): array
    {
        if ($surface === 'auto') {
            return BlockStyle::pageColors($style, Themes::pageColors($theme, $variant));
        }
        if ($surface === 'custom') {
            return [];
        }
        foreach (array_unique([$variant, '', ...array_map(strval(...), array_keys(Data::map($theme, 'variants')))]) as $v) {
            if (Themes::isDark($theme, $v) === ($surface === 'dark')) {
                return Themes::pageColors($theme, $v);
            }
        }

        return self::NEUTRAL[$surface] ?? self::NEUTRAL['light'];
    }

    /**
     * Junta o que foi escolhido com as cores de partida. O que ninguém escolheu se ajusta ao fundo, para continuar legível.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $own
     *
     * @return array{background: string, text: string, muted: string, border: string, button_bg: string, button_text: string, accent: string}
     */
    private static function palette(array $base, array $own): array
    {
        $bg = Data::str($own, 'background', Data::str($base, 'background', '#ffffff'));
        $fits = static fn (string $c, string $on): bool => $c !== '' && Color::contrast($c, $on) >= self::MIN;
        $best = static fn (string $on): string => Color::contrast('#ffffff', $on) >= Color::contrast('#000000', $on) ? '#ffffff' : '#000000';
        $text = Data::str($own, 'text', $fits(Data::str($base, 'text'), $bg) ? Data::str($base, 'text') : $best($bg));
        $soft = static fn (string $k, string $from): string => Data::str($own, $k, $fits(Data::str($base, $from), $bg) ? Data::str($base, $from) : $text);
        $button = Data::str($own, 'button_bg', $bg);

        return [
            'background' => $bg, 'text' => $text, 'muted' => $soft('muted', 'text_soft'), 'border' => Data::str($own, 'border', isset($own['background']) ? $text : Data::str($base, 'line', $text)),
            'button_bg' => $button, 'button_text' => Data::str($own, 'button_text', $fits($text, $button) ? $text : $best($button)), 'accent' => $soft('accent', 'link'),
        ];
    }

    /**
     * @param array<string, string> $p
     *
     * @return list<array{string, string, float, string}>
     */
    private static function bad(array $p): array
    {
        $out = [];
        foreach ([['text', 'background'], ['muted', 'background'], ['accent', 'background'], ['button_text', 'button_bg']] as [$front, $back]) {
            $ratio = Color::contrast($p[$front], $p[$back]);
            if ($ratio < self::MIN) {
                $out[] = [$front, $back, $ratio, Color::nearest($p[$front], [$p[$back]], self::MIN)];
            }
        }

        return $out;
    }

    /**
     * As cores do aviso nesta página. Vazio quando ele só acompanha as da página, como sempre foi.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $colors as escolhidas pelo dono
     * @param array<string, mixed> $style fundo escolhido só para a página
     * @param string $mark como a página é marcada quando usa este esquema
     */
    public static function css(array $theme, string $surface, array $colors, string $variant, array $style = [], string $mark = ''): string
    {
        $colors = array_filter($colors, static fn (mixed $v): bool => $v !== '');
        if ($surface === 'auto' && $colors === []) {
            return '';
        }
        $base = self::base($theme, $surface, $variant, $style);
        $p = self::palette($base, $colors);
        if (self::bad($p) !== []) {
            // O tema mudou depois da escolha e as duas não combinam mais: vale o que se lê.
            $p = self::palette($base === [] ? self::NEUTRAL['light'] : $base, []);
        }
        $s = ltrim($mark . ' .consentimento');

        return "$s{--fundo:{$p['background']};--superficie:{$p['button_bg']};--texto:{$p['text']};--texto-suave:{$p['muted']};--linha:{$p['border']};--link:{$p['accent']};--aviso-botao:{$p['button_bg']};--aviso-botao-texto:{$p['button_text']};}$s .consentimento-acoes button:hover{text-decoration:underline;}";
    }
}
