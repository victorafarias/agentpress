<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Estilo próprio de um bloco ou de uma página, escolhido em uma lista fechada de opções e nunca escrito em CSS.
 * As cores dos textos são calculadas a partir do fundo: nenhuma combinação daqui fica ilegível.
 */
final class BlockStyle
{
    public const SPACES = ['none' => '0px', 'xsmall' => '0.5rem', 'small' => '1rem', 'medium' => '2rem', 'large' => '3.5rem', 'xlarge' => '6rem'];
    public const WIDTHS = ['xsmall' => '20rem', 'small' => '32rem', 'medium' => '44rem', 'large' => '64rem', 'xlarge' => '80rem'];
    /** opção => valores. As que faltam aqui (cores, fundo e telas) têm conferência própria. */
    public const OPTIONS = [
        'width' => ['text', 'wide', 'full'],
        'content_width' => ['xsmall', 'small', 'medium', 'large', 'xlarge'],
        'max_width' => ['xsmall', 'small', 'medium', 'large', 'xlarge'],
        'align' => ['start', 'center', 'end'],
        'text_align' => ['start', 'center', 'end'],
        'padding' => ['none', 'xsmall', 'small', 'medium', 'large', 'xlarge'],
        'margin_top' => ['none', 'xsmall', 'small', 'medium', 'large', 'xlarge'],
        'margin_bottom' => ['none', 'xsmall', 'small', 'medium', 'large', 'xlarge'],
        'border' => ['none', 'thin', 'medium', 'thick'],
        'border_sides' => ['all', 'top', 'bottom', 'left', 'right'],
        'radius' => ['none', 'small', 'medium', 'large'],
        'shadow' => ['none', 'small', 'medium', 'large'],
        'position' => ['normal', 'sticky', 'top_bar', 'floating'],
        'corner' => ['bottom_right', 'bottom_left', 'bottom'],
    ];
    /** O que a página inteira aceita. */
    public const PAGE = ['width' => ['narrow', 'normal', 'wide'], 'spacing' => ['compact', 'normal', 'airy']];
    /** Telas, do mesmo tamanho em todo lugar: até 40rem, de 40 a 64rem e acima. */
    public const SCREENS = ['phone', 'tablet', 'desktop'];
    private const QUERIES = ['phone' => '(max-width: 39.99rem)', 'tablet' => '(min-width: 40rem) and (max-width: 63.99rem)', 'desktop' => '(min-width: 64rem)'];
    /** Trocas por tela, da maior para a menor: a do celular vale por último. */
    private const CHANGES = ['tablet' => '(max-width: 63.99rem)', 'phone' => '(max-width: 39.99rem)'];
    /** Mudar de cor ou soltar da página por tamanho de tela não tem uso que compense o que complica. */
    private const FIXED = ['background', 'text', 'border_color', 'corner', 'hide_on', 'tablet', 'phone'];
    private const MIN = 4.5;

    /**
     * Confere e limpa. O que vale como padrão não é gravado.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed> $colors as cores do tema
     * @param \Closure(string, string): void $bad campo e problema
     *
     * @return array<string, mixed>
     */
    public static function read(array $in, array $colors, \Closure $bad): array
    {
        $out = self::choices($in, self::OPTIONS, '', $bad, ['background', 'text', 'border_color', 'hide_on', 'tablet', 'phone']);
        $out = self::surface($in, $colors, $bad) + $out;
        if (isset($in['border_color'])) {
            $c = self::color($in['border_color']);
            $c === null ? $bad('border_color', self::colorHelp()) : $out['border_color'] = $c;
        }
        $hide = array_values(array_unique(Data::strings($in, 'hide_on')));
        if (array_diff($hide, self::SCREENS) !== []) {
            $bad('hide_on', 'use a list with ' . implode(', ', self::SCREENS));
        } elseif (count($hide) === count(self::SCREENS)) {
            $bad('hide_on', 'the block would never appear. Remove it instead');
        } elseif ($hide !== []) {
            $out['hide_on'] = $hide;
        }
        foreach (array_keys(self::CHANGES) as $screen) {
            $given = Data::map($in, $screen);
            foreach (array_intersect(self::FIXED, array_keys($given)) as $k) {
                $bad("$screen.$k", 'the same on every screen: set it outside of ' . $screen);
            }
            if (isset($given['position']) && $given['position'] !== 'normal') {
                $bad("$screen.position", 'only "normal", to let the block go of the screen on this size');
            }
            $change = self::choices(array_diff_key($given, array_flip(self::FIXED)), self::OPTIONS, $screen . '.', $bad);
            if ($change !== []) {
                $out[$screen] = $change;
            }
        }
        if (isset($out['corner']) && ($out['position'] ?? '') !== 'floating') {
            $bad('corner', 'only with position "floating"');
        }

        return array_filter($out, static fn (mixed $v): bool => $v !== []);
    }

    /**
     * @param array<string, mixed> $in
     * @param array<string, mixed> $colors
     * @param \Closure(string, string): void $bad
     *
     * @return array<string, mixed>
     */
    public static function readPage(array $in, array $colors, \Closure $bad): array
    {
        return self::surface($in, $colors, $bad) + self::choices($in, self::PAGE, '', $bad, ['background', 'text']);
    }

    /**
     * @param array<string, mixed> $in
     * @param array<string, list<string>> $options
     * @param \Closure(string, string): void $bad
     * @param list<string> $others conferidas em outro lugar
     *
     * @return array<string, mixed>
     */
    private static function choices(array $in, array $options, string $at, \Closure $bad, array $others = []): array
    {
        $out = [];
        foreach ($in as $k => $v) {
            if ($v === null || $v === '' || in_array($k, $others, true)) {
                continue;
            }
            if (!isset($options[$k])) {
                $bad($at . $k, 'unknown. Use: ' . implode(', ', [...$others, ...array_keys($options)]));
            } elseif (!in_array($v, $options[$k], true)) {
                $bad($at . $k, 'use one of: ' . implode(', ', $options[$k]));
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * Fundo e cor do texto, que só fazem sentido juntos.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed> $colors
     * @param \Closure(string, string): void $bad
     *
     * @return array<string, mixed>
     */
    private static function surface(array $in, array $colors, \Closure $bad): array
    {
        $out = [];
        $given = $in['background'] ?? null;
        if (is_array($given) && $given !== []) {
            $g = Data::toMap($given);
            $from = self::color($g['from'] ?? null);
            $to = self::color($g['to'] ?? null);
            $angle = $g['angle'] ?? 180;
            $shape = Data::str($g, 'shape', 'linear');
            if ($from === null || $to === null || array_diff(array_keys($g), ['from', 'to', 'angle', 'shape']) !== [] || !is_int($angle) || $angle < 0 || $angle > 360 || !in_array($shape, ['linear', 'radial'], true)) {
                $bad('background', 'a gradient is {"from": color, "to": color, "angle": 0 to 360, "shape": "linear" or "radial"}. ' . ucfirst(self::colorHelp()));

                return [];
            }
            $out['background'] = ['from' => $from, 'to' => $to] + ($shape === 'radial' ? ['shape' => 'radial'] : ['angle' => $angle]);
        } elseif (is_string($given) && $given !== '') {
            $c = self::color($given);
            if ($c === null) {
                $bad('background', self::colorHelp() . ', or a gradient {"from", "to", "angle"}');

                return [];
            }
            $out['background'] = $c;
        } elseif ($given !== null && $given !== '' && $given !== []) {
            $bad('background', self::colorHelp());
        }
        $text = $in['text'] ?? null;
        if ($text !== null && $text !== '') {
            $c = self::color($text);
            if ($c === null) {
                $bad('text', self::colorHelp());
            } elseif (!isset($out['background'])) {
                $bad('text', 'needs background: the color of the text is checked against it');
            } else {
                $out['text'] = $c;
            }
        }
        if (isset($out['background'])) {
            $stops = self::stops($out['background'], $colors);
            $asked = isset($out['text']) ? self::hex($out['text'], $colors) : null;
            if ($asked !== null && self::worst($asked, $stops) < self::MIN) {
                $bad('text', 'hard to read over this background (contrast ' . round(self::worst($asked, $stops), 2) . ', needs ' . self::MIN . '). The nearest that works: ' . Color::nearest($asked, $stops, self::MIN) . '. Leave text out to let the site choose');
            } elseif (self::worst(self::readable($stops, $colors, null), $stops) < self::MIN) {
                $bad('background', 'no color of text is readable over the whole gradient: bring "from" and "to" closer, both dark or both light');
            }
        }

        return $out;
    }

    private static function color(mixed $v): ?string
    {
        return !is_string($v) ? null : (in_array($v, Themes::COLORS, true) ? $v : (str_starts_with($v, '#') ? Color::normalize($v) : null));
    }

    private static function colorHelp(): string
    {
        return 'use a color of the theme (' . implode(', ', Themes::COLORS) . ') or #rrggbb';
    }

    /** @param array<string, mixed> $colors */
    private static function hex(mixed $color, array $colors): string
    {
        $c = Data::toStr($color);

        return Color::normalize(Data::str($colors, $c, $c)) ?? '#000000';
    }

    /**
     * As cores por trás do texto. No meio de um degradê pode haver uma mais clara ou mais escura do que as duas pontas.
     *
     * @param array<string, mixed> $colors
     *
     * @return non-empty-list<string>
     */
    private static function stops(mixed $background, array $colors): array
    {
        if (!is_array($background)) {
            return [self::hex($background, $colors)];
        }
        $a = Color::rgb(self::hex($background['from'] ?? '', $colors)) ?? [0, 0, 0];
        $b = Color::rgb(self::hex($background['to'] ?? '', $colors)) ?? [0, 0, 0];
        $out = [];
        foreach ([0, 0.25, 0.5, 0.75, 1] as $at) {
            $out[] = sprintf('#%02x%02x%02x', ...array_map(static fn (int $x, int $y): int => (int) round($x + ($y - $x) * $at), $a, $b));
        }

        return $out;
    }

    /** @param list<string> $stops */
    private static function worst(string $color, array $stops): float
    {
        return min(array_map(static fn (string $s): float => Color::contrast($color, $s), $stops === [] ? ['#808080'] : $stops));
    }

    /**
     * A cor de texto pedida, se der para ler; senão, a primeira do tema que der; senão, a melhor entre preto e branco.
     *
     * @param non-empty-list<string> $stops
     * @param array<string, mixed> $colors
     */
    private static function readable(array $stops, array $colors, ?string $asked): string
    {
        $try = array_values(array_filter([$asked, self::hex('text', $colors), self::hex('background', $colors), '#ffffff', '#000000']));
        foreach ($try as $c) {
            if (self::worst($c, $stops) >= self::MIN) {
                return $c;
            }
        }
        usort($try, static fn (string $a, string $b): int => self::worst($b, $stops) <=> self::worst($a, $stops));

        return $try[0] ?? '#000000';
    }

    /**
     * As variáveis de cor de quem fica sobre este fundo: texto, links, botões e fios.
     *
     * @param array<string, mixed> $style
     * @param array<string, mixed> $colors
     */
    private static function palette(array $style, array $colors): string
    {
        $stops = self::stops($style['background'] ?? '', $colors);
        $text = self::readable($stops, $colors, isset($style['text']) ? self::hex($style['text'], $colors) : null);
        $primary = self::hex('primary', $colors);
        $keeps = self::worst($primary, $stops) >= self::MIN;
        $on = $keeps ? self::hex('on_primary', $colors) : self::readable([$text], ['text' => $stops[0], 'background' => '#ffffff'], null);

        return '--fundo:' . $stops[0] . ';--superficie:' . $stops[0] . ";--texto:$text;--texto-suave:$text;--linha:color-mix(in srgb, $text 40%, transparent);--destaque:" . ($keeps ? $primary : $text) . ";--sobre-destaque:$on;color:$text;";
    }

    /** @param array<string, mixed> $colors */
    private static function paint(mixed $background, array $colors): string
    {
        if (!is_array($background)) {
            return self::hex($background, $colors);
        }
        [$from, $to] = [self::hex($background['from'] ?? '', $colors), self::hex($background['to'] ?? '', $colors)];

        return ($background['shape'] ?? '') === 'radial' ? "radial-gradient(circle, $from, $to)" : 'linear-gradient(' . Data::toInt($background['angle'] ?? 180, 180) . "deg, $from, $to)";
    }

    /** @param array<string, mixed> $style */
    public static function name(array $style): string
    {
        return 'e-' . substr(hash('sha256', Json::canonical($style)), 0, 10);
    }

    /**
     * @param array<string, mixed> $style já conferido por read()
     * @param array<string, mixed> $colors as cores desta página
     */
    public static function css(array $style, array $colors): string
    {
        // Quatro vezes a mesma classe: o que a pessoa escolheu vale mais do que as regras de cada bloco.
        $s = str_repeat('.' . self::name($style), 4);
        $position = Data::str($style, 'position');
        $body = '';
        if (isset($style['background'])) {
            $body .= self::palette($style, $colors) . 'background:' . self::paint($style['background'], $colors) . ';';
            $style += ['padding' => 'medium'];
        }
        if ($position === 'floating') {
            // Sempre com fundo: ele passa por cima do resto da página.
            $body = ($body === '' ? 'background:var(--fundo);color:var(--texto);' : $body);
            $style += ['padding' => 'small', 'shadow' => 'medium', 'radius' => 'medium'];
        } elseif ($position === 'top_bar') {
            $body = ($body === '' ? 'background:var(--fundo);color:var(--texto);' : $body);
            $style = ['width' => 'full'] + $style + ['padding' => 'xsmall', 'margin_top' => 'none'];
        }
        if (isset($style['border'])) {
            $line = ['none' => '0px', 'thin' => '1px', 'medium' => '2px', 'thick' => '4px'][Data::str($style, 'border')] ?? '1px';
            $sides = Data::str($style, 'border_sides', 'all');
            $body .= ($sides === 'all' ? 'border' : 'border-' . $sides) . ":$line solid " . (isset($style['border_color']) ? self::hex($style['border_color'], $colors) : 'var(--linha)') . ';';
        }
        $css = $s . '{' . $body . self::box($style) . match ($position) {
            'top_bar' => 'order:-1;position:sticky;top:0;z-index:20;max-height:33vh;overflow:auto;',
            'floating' => self::floating(Data::str($style, 'corner', 'bottom_right')),
            default => '',
        } . '}' . self::band($s, $style) . (isset($style['radius']) ? "$s>*{border-radius:inherit;}" : '');
        if ($position === 'sticky') {
            // Só onde há colunas lado a lado: empilhado, ele cobriria o que vem depois.
            $css .= "@media (min-width: 64rem){{$s}{position:sticky;top:calc(var(--barra,0px) + 1rem);align-self:start;max-height:calc(100vh - var(--barra,0px) - 2rem);overflow:auto;}}";
        }
        foreach (self::CHANGES as $screen => $query) {
            $c = Data::map($style, $screen);
            if ($position === 'floating' && Data::str($c, 'position') !== 'normal') {
                // Tamanho e lugar de quem flutua são dele em qualquer tela.
                $c = array_diff_key($c, ['width' => 1, 'max_width' => 1, 'align' => 1, 'margin_top' => 1, 'margin_bottom' => 1]);
            }
            $rules = self::box($c) . (Data::str($c, 'position') === 'normal' ? self::loose() : '');
            $css .= $rules === '' ? '' : "@media $query{{$s}{" . $rules . '}' . self::band($s, $c) . '}';
        }
        foreach (Data::strings($style, 'hide_on') as $screen) {
            $css .= '@media ' . (self::QUERIES[$screen] ?? 'not all') . "{{$s}{display:none;}}";
        }
        if (in_array($position, ['sticky', 'top_bar', 'floating'], true)) {
            // Tela muito baixa, como a do celular deitado ou com muito zoom, e papel: o bloco volta para o lugar dele.
            $css .= "@media (max-height: 26rem), print{{$s}{" . self::loose() . '}}';
        }
        if ($position === 'top_bar') {
            // O que recebe foco ou é aberto por um link não pode parar atrás da barra (WCAG 2.4.11).
            // A altura de verdade é medida pelo script do site; esta vale até lá.
            $css .= ':root{--barra:4.5rem;scroll-padding-top:calc(var(--barra) + 1rem);}' . $s . ':first-child+:is(.k-core-hero,.k-core-group,.k-core-cta,.k-core-layout:has(>.lateral-app)){margin-top:calc(clamp(2.75rem, 6vw, 5rem) * var(--ritmo) * -1);}';
        } elseif ($position === 'floating') {
            $css .= ':root{scroll-padding-bottom:9rem;}@media (min-height: 26.01rem){body{padding-bottom:7rem;}}';
        }

        return $css;
    }

    /**
     * As faixas só existem na grade da página: dentro de outro bloco, o nome de uma delas criaria uma coluna a mais.
     *
     * @param array<string, mixed> $style
     */
    private static function band(string $s, array $style): string
    {
        $line = ['text' => 'texto', 'wide' => 'larga', 'full' => 'cheia'][Data::str($style, 'width')] ?? '';

        return $line === '' ? '' : ".miolo>$s{grid-column:$line;}";
    }

    /** Presa à tela, mas sem poder cobri-la: no máximo 24rem de largura e um terço da altura. */
    private static function floating(string $corner): string
    {
        return 'position:fixed;z-index:30;bottom:1rem;box-sizing:border-box;width:fit-content;max-width:min(24rem, 100vw - 2rem);max-height:33vh;overflow:auto;margin:0;' . match ($corner) {
            'bottom_left' => 'left:1rem;right:auto;',
            'bottom' => 'left:1rem;right:1rem;margin-inline:auto;',
            default => 'right:1rem;left:auto;',
        };
    }

    private static function loose(): string
    {
        return 'position:static;max-height:none;width:auto;';
    }

    /**
     * O que pode mudar de uma tela para outra.
     *
     * @param array<string, mixed> $style
     */
    private static function box(array $style): string
    {
        $out = '';
        $width = Data::str($style, 'width');
        // Alguns blocos têm uma largura máxima própria, que não deixaria a faixa valer.
        $out .= $width === '' ? '' : 'max-width:none;';
        $space = static fn (string $k): string => self::SPACES[Data::str($style, $k)] ?? '';
        if (isset($style['padding'])) {
            $p = $space('padding');
            $out .= 'padding:' . ($p === '0px' ? '0;' : "calc($p * var(--ritmo));");
        }
        if (isset($style['content_width']) || ($width === 'full' && isset($style['padding']) && $style['padding'] !== 'none')) {
            // O fundo vai até a borda e o conteúdo fica alinhado com o resto da página.
            $out .= 'padding-inline:max(var(--margem), (100% - ' . (self::WIDTHS[Data::str($style, 'content_width')] ?? 'var(--largura)') . ') / 2);';
        }
        foreach (['margin_top' => 'margin-top', 'margin_bottom' => 'margin-bottom'] as $k => $property) {
            $out .= isset($style[$k]) ? $property . ':calc(' . $space($k) . ' * var(--ritmo));' : '';
        }
        if (isset($style['max_width'])) {
            $out .= 'box-sizing:border-box;width:100%;max-width:' . (self::WIDTHS[Data::str($style, 'max_width')] ?? 'none') . ';';
        }
        $align = Data::str($style, 'align');
        if ($align !== '') {
            $out .= "justify-self:$align;" . ['start' => 'margin-left:0;margin-right:auto;', 'center' => 'margin-left:auto;margin-right:auto;', 'end' => 'margin-left:auto;margin-right:0;'][$align];
        }
        $out .= isset($style['text_align']) ? 'text-align:' . Data::str($style, 'text_align') . ';' : '';
        $out .= isset($style['radius']) ? 'border-radius:' . ['none' => '0', 'small' => '4px', 'medium' => '12px', 'large' => '28px'][Data::str($style, 'radius')] . ';' : '';
        $out .= isset($style['shadow']) ? 'box-shadow:' . ['none' => 'none', 'small' => '0 1px 3px rgb(0 0 0 / 0.2)', 'medium' => '0 6px 20px rgb(0 0 0 / 0.18)', 'large' => '0 18px 48px rgb(0 0 0 / 0.24)'][Data::str($style, 'shadow')] . ';' : '';

        return $out;
    }

    /**
     * A folha de estilo já é só desta página: as regras valem para ela inteira, sem precisar de uma classe.
     *
     * @param array<string, mixed> $style já conferido por readPage()
     * @param array<string, mixed> $colors
     */
    public static function pageCss(array $style, array $colors): string
    {
        $vars = isset($style['background']) ? self::palette($style, $colors) : '';
        $width = Data::str($style, 'width');
        $spacing = Data::str($style, 'spacing');
        $vars .= ($width === '' ? '' : '--largura:' . (Themes::SHAPES['width'][$width] ?? '72rem') . ';') . ($spacing === '' ? '' : '--ritmo:' . (Themes::SHAPES['spacing'][$spacing] ?? '1') . ';');

        // Vem depois das cores da variante e vale mais do que elas.
        return ($vars === '' ? '' : ":root:root:root{{$vars}}") . (isset($style['background']) ? 'body{background:' . self::paint($style['background'], $colors) . ';}' : '');
    }
}
