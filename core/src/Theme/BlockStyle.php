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
    /** Quanto da tela o bloco ocupa, no mínimo, com o conteúdo no meio. */
    public const SHADOWS = ['none' => 'none', 'small' => '0 1px 3px rgb(0 0 0 / 0.2)', 'medium' => '0 6px 20px rgb(0 0 0 / 0.18)', 'large' => '0 18px 48px rgb(0 0 0 / 0.24)'];
    private const HEIGHTS = ['half' => '50vh', 'screen' => '100vh'];
    /** Desfoque do que passa por trás da barra do topo. */
    private const BLURS = ['small' => '6px', 'medium' => '12px', 'large' => '20px'];
    /** Blocos que aceitam foto de fundo: os que seguram outros, para o texto e o formulário ficarem sobre ela. */
    public const PHOTO = ['core/layout', 'core/group'];
    public const PHOTO_POSITIONS = ['center', 'top', 'bottom', 'left', 'right'];
    private const OVERLAY = 60;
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
        'corner' => ['bottom_right', 'bottom_left', 'bottom', 'bottom_bar'],
        'appear' => ['always', 'after_first'],
        'min_height' => ['half', 'screen'],
        'backdrop_blur' => ['none', 'small', 'medium', 'large'],
    ];
    /** O que a página inteira aceita. */
    public const PAGE = ['width' => ['narrow', 'normal', 'wide'], 'spacing' => ['compact', 'normal', 'airy'], 'top_space' => ['none', 'small', 'normal', 'large', 'xlarge'], 'header_position' => Frame::POSITIONS];
    /** Telas, do mesmo tamanho em todo lugar: até 40rem, de 40 a 64rem e acima. */
    public const SCREENS = ['phone', 'tablet', 'desktop'];
    private const QUERIES = ['phone' => '(max-width: 39.99rem)', 'tablet' => '(min-width: 40rem) and (max-width: 63.99rem)', 'desktop' => '(min-width: 64rem)'];
    /** Trocas por tela, da maior para a menor: a do celular vale por último. */
    private const CHANGES = ['tablet' => '(max-width: 63.99rem)', 'phone' => '(max-width: 39.99rem)'];
    /** Mudar de cor ou soltar da página por tamanho de tela não tem uso que compense o que complica. */
    private const FIXED = ['background', 'background_image', 'text', 'border_color', 'corner', 'appear', 'backdrop_blur', 'hide_on', 'tablet', 'phone'];
    private const MIN = 4.5;
    /** Botão que quase some no fundo troca de cor. Abaixo disto, o olho não separa um do outro. */
    private const SEEN = 1.3;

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
        $out = self::choices($in, self::OPTIONS, '', $bad, ['background', 'background_image', 'text', 'border_color', 'hide_on', 'tablet', 'phone']);
        $out = self::surface($in, $colors, $bad, true) + $out;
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
        if (($out['appear'] ?? 'always') !== 'always' && ($out['position'] ?? '') !== 'floating') {
            $bad('appear', 'only with position "floating"');
        }
        if (($out['backdrop_blur'] ?? 'none') !== 'none') {
            if (($out['position'] ?? '') !== 'top_bar') {
                $bad('backdrop_blur', 'only with position "top_bar"');
            } elseif (is_array($out['background'] ?? null)) {
                $bad('backdrop_blur', 'needs a background of a single color, or none: a gradient is not made transparent');
            }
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
    private static function surface(array $in, array $colors, \Closure $bad, bool $photo = false): array
    {
        $out = [];
        $given = $in['background'] ?? null;
        $image = $photo ? ($in['background_image'] ?? null) : null;
        if ($image !== null && $image !== '' && $image !== []) {
            if ($given !== null && $given !== '' && $given !== []) {
                $bad('background', 'use only one: background_image already has a color over it, in overlay.color');

                return [];
            }
            $image = self::photo(Data::toMap($image), $bad);
            if ($image === null) {
                return [];
            }
            $out['background_image'] = $image;
        } elseif (is_array($given) && $given !== []) {
            $c = self::gradient(Data::toMap($given));
            if ($c === null) {
                $bad('background', self::GRADIENT . ucfirst(self::colorHelp()));

                return [];
            }
            $out['background'] = $c;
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
            } elseif (!isset($out['background']) && !isset($out['background_image'])) {
                $bad('text', 'needs background' . ($photo ? ' or background_image' : '') . ': the color of the text is checked against it');
            } else {
                $out['text'] = $c;
            }
        }
        if (isset($out['background_image'])) {
            $asked = isset($out['text']) ? self::hex($out['text'], $colors) : null;
            $image = $out['background_image'];
            $given = Data::int($image, 'overlay.opacity');
            for ($opacity = $given; $opacity <= 100; ++$opacity) {
                $stops = self::behind(['overlay' => ['opacity' => $opacity] + Data::map($image, 'overlay')] + $image, $colors);
                if (self::worst($asked ?? self::readable($stops, $colors, null), $stops) >= self::MIN) {
                    break;
                }
            }
            if ($opacity > 100) {
                $bad($asked === null ? 'background_image.overlay.color' : 'text', 'hard to read over this overlay.color, whatever its opacity. Use a darker or lighter one' . ($asked === null ? '' : ', or leave text out to let the site choose'));
            } elseif ($opacity > $given) {
                $bad('background_image.overlay.opacity', "the text would be hard to read over the light and dark parts of a photo. Use at least $opacity");
            }
        } elseif (isset($out['background'])) {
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

    private const GRADIENT = 'a gradient is {"from": color, "to": color, "angle": 0 to 360, "shape": "linear" or "radial"}. ';

    /**
     * @param array<string, mixed> $g
     *
     * @return array<string, mixed>|null
     */
    private static function gradient(array $g): ?array
    {
        $from = self::color($g['from'] ?? null);
        $to = self::color($g['to'] ?? null);
        $angle = $g['angle'] ?? 180;
        $shape = Data::str($g, 'shape', 'linear');
        if ($from === null || $to === null || array_diff(array_keys($g), ['from', 'to', 'angle', 'shape']) !== [] || !is_int($angle) || $angle < 0 || $angle > 360 || !in_array($shape, ['linear', 'radial'], true)) {
            return null;
        }

        return ['from' => $from, 'to' => $to] + ($shape === 'radial' ? ['shape' => 'radial'] : ['angle' => $angle]);
    }

    /**
     * Foto de fundo. Se a imagem existe na biblioteca, quem confere é quem lê o bloco.
     *
     * @param array<string, mixed> $in
     * @param \Closure(string, string): void $bad
     *
     * @return array<string, mixed>|null
     */
    private static function photo(array $in, \Closure $bad): ?array
    {
        $over = Data::map($in, 'overlay');
        foreach ([...array_diff(array_keys($in), ['media', 'overlay', 'position']), ...array_map(static fn (string $k): string => 'overlay.' . $k, array_diff(array_keys($over), ['color', 'opacity']))] as $k) {
            $bad("background_image.$k", 'unknown. Use {"media": image id, "overlay": {"color": color or gradient, "opacity": 0 to 100}, "position": ' . implode(', ', self::PHOTO_POSITIONS) . '}');
        }
        $media = Data::str($in, 'media');
        $asked = $over['color'] ?? '#000000';
        $color = is_array($asked) ? self::gradient(Data::toMap($asked)) : self::color($asked);
        $opacity = $over['opacity'] ?? self::OVERLAY;
        $position = Data::str($in, 'position');
        if ($media === '') {
            $bad('background_image.media', 'required: an image id from media_search or media_upload');
        }
        if ($color === null) {
            $bad('background_image.overlay.color', is_array($asked) ? self::GRADIENT . ucfirst(self::colorHelp()) : self::colorHelp() . ', or a gradient {"from", "to", "angle"}');
        }
        if (!is_int($opacity) || $opacity < 0 || $opacity > 100) {
            $bad('background_image.overlay.opacity', 'use a whole number from 0 to 100');
        }
        if ($position !== '' && !in_array($position, self::PHOTO_POSITIONS, true)) {
            $bad('background_image.position', 'use one of: ' . implode(', ', self::PHOTO_POSITIONS) . '. Without it, the focal point of the image is used');
        }

        return $media === '' || $color === null || !is_int($opacity) || $opacity < 0 || $opacity > 100 ? null : ['media' => $media, 'overlay' => ['color' => $color, 'opacity' => $opacity]] + ($position === '' ? [] : ['position' => $position]);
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
        $c = $c === 'link' && !isset($colors['link']) ? 'primary' : $c;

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

    /**
     * As cores que podem ficar por trás do texto sobre uma foto. A foto é qualquer uma, então valem os extremos e o meio dela.
     *
     * @param array<string, mixed> $image
     * @param array<string, mixed> $colors
     *
     * @return non-empty-list<string>
     */
    private static function behind(array $image, array $colors): array
    {
        return self::over(self::stops(Data::get($image, 'overlay.color'), $colors), Data::int($image, 'overlay.opacity', self::OVERLAY) / 100);
    }

    /**
     * Uma cor quase opaca sobre o que quer que esteja atrás.
     *
     * @param non-empty-list<string> $colors
     *
     * @return non-empty-list<string>
     */
    private static function over(array $colors, float $alpha): array
    {
        $out = [];
        foreach ($colors as $c) {
            foreach ([0, 64, 128, 192, 255] as $gray) {
                $out[] = sprintf('#%02x%02x%02x', ...array_map(static fn (int $v): int => (int) round($v * $alpha + $gray * (1 - $alpha)), Color::rgb($c) ?? [0, 0, 0]));
            }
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
     * @param non-empty-list<string> $stops as cores por trás do texto
     * @param string $solid a que representa o fundo
     * @param array<string, mixed> $style
     * @param array<string, mixed> $colors
     * @param list<string>|null $behind contra o que o botão é medido, quando não é o mesmo: ele tem fundo próprio e não depende do que passa por trás
     */
    private static function palette(array $stops, string $solid, array $style, array $colors, ?array $behind = null): string
    {
        $text = self::readable($stops, $colors, isset($style['text']) ? self::hex($style['text'], $colors) : null);
        $primary = self::hex('primary', $colors);
        $link = self::hex('link', $colors);
        // Onde o tema separa as duas cores, a do botão só precisa ser vista: o texto dele já foi conferido sobre ela.
        $keeps = self::worst($primary, $behind ?? $stops) >= ($link === $primary ? self::MIN : self::SEEN);
        $link = self::worst($link, $stops) >= self::MIN ? $link : $text;
        $on = $keeps ? self::hex('on_primary', $colors) : self::readable([$text], ['text' => $solid, 'background' => '#ffffff'], null);

        return "--fundo:$solid;--superficie:$solid;--texto:$text;--texto-suave:$text;--linha:color-mix(in srgb, $text 40%, transparent);--destaque:" . ($keeps ? $primary : $text) . ";--sobre-destaque:$on;--link:$link;color:$text;";
    }

    /** @param array<string, mixed> $colors */
    private static function paint(mixed $background, array $colors, float $alpha = 1): string
    {
        if (!is_array($background)) {
            return self::hex($background, $colors);
        }
        [$from, $to] = [self::hex($background['from'] ?? '', $colors), self::hex($background['to'] ?? '', $colors)];
        if ($alpha < 1) {
            [$from, $to] = [self::clear($from, $alpha), self::clear($to, $alpha)];
        }

        return ($background['shape'] ?? '') === 'radial' ? "radial-gradient(circle, $from, $to)" : 'linear-gradient(' . Data::toInt($background['angle'] ?? 180, 180) . "deg, $from, $to)";
    }

    /**
     * As cores da página depois do fundo que ela escolheu para si.
     *
     * @param array<string, mixed> $style já conferido por readPage()
     * @param array<string, mixed> $colors
     *
     * @return array<string, mixed>
     */
    public static function pageColors(array $style, array $colors): array
    {
        if (!isset($style['background'])) {
            return $colors;
        }
        $stops = self::stops($style['background'], $colors);

        return ['background' => $stops[0], 'text' => self::readable($stops, $colors, isset($style['text']) ? self::hex($style['text'], $colors) : null)] + $colors;
    }

    /** @param array<string, mixed> $style */
    public static function name(array $style): string
    {
        return 'e-' . substr(hash('sha256', Json::canonical($style)), 0, 10);
    }

    /** Cor com transparência. */
    private static function clear(string $hex, float $alpha): string
    {
        return 'rgb(' . implode(' ', Color::rgb($hex) ?? [0, 0, 0]) . ' / ' . round($alpha, 2) . ')';
    }

    /**
     * Tudo que depende das cores do esquema em uso: a página que troca de esquema recebe isto duas vezes.
     *
     * @param array<string, mixed> $style
     * @param array<string, mixed> $colors
     * @param array<string, array{url: string, small: string, focus: string}> $photos
     * @param array<string, mixed> $page as cores da página depois do fundo que ela mesma escolheu
     *
     * @return array{string, string} regras do bloco e o que vem depois delas
     */
    private static function skin(string $s, array $style, array $colors, array $photos, array $page): array
    {
        $blur = self::BLURS[Data::str($style, 'backdrop_blur')] ?? '';
        if (isset($style['background_image'])) {
            $image = Data::map($style, 'background_image');
            $over = Data::get($image, 'overlay.color');
            $alpha = Data::int($image, 'overlay.opacity', self::OVERLAY) / 100;
            $solid = self::stops($over, $colors)[0];
            $veil = is_array($over)
                ? self::paint($over, $colors, $alpha)
                : 'linear-gradient(' . self::clear($solid, $alpha) . ',' . self::clear($solid, $alpha) . ')';
            $photo = $photos[Data::str($image, 'media')] ?? null;
            $at = Data::str($image, 'position', $photo['focus'] ?? 'center');
            // A cor vem por baixo: enquanto a foto não chega, ou se ela saiu da biblioteca, o texto continua legível.
            $rule = static fn (string $url): string => "background:$veil,url(\"$url\") $at/cover no-repeat,$solid;";

            return [self::palette(self::behind($image, $colors), $solid, $style, $colors, [$solid]) . ($photo === null ? "background:$solid;" : $rule($photo['url'])), $photo === null || $photo['small'] === $photo['url'] ? '' : '@media ' . self::QUERIES['phone'] . "{{$s}{" . $rule($photo['small']) . '}}'];
        }
        if ($blur !== '') {
            $colors = isset($style['background']) ? $colors : $page;
            $solid = self::hex($style['background'] ?? 'background', $colors);
            for ($alpha = 0.6; $alpha < 0.96; $alpha += 0.05) {
                $stops = self::over([$solid], $alpha);
                if (self::worst(self::readable($stops, $colors, isset($style['text']) ? self::hex($style['text'], $colors) : null), $stops) >= self::MIN) {
                    return [self::palette($stops, $solid, $style, $colors, [$solid]) . "background:$solid;", '@supports (backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px)){' . "@media not (prefers-reduced-transparency: reduce){{$s}{background:" . self::clear($solid, $alpha) . ";-webkit-backdrop-filter:blur($blur);backdrop-filter:blur($blur);}}}"];
                }
            }
        }

        return [isset($style['background']) ? self::palette(self::stops($style['background'], $colors), self::stops($style['background'], $colors)[0], $style, $colors) . 'background:' . self::paint($style['background'], $colors) . ';' : '', ''];
    }

    /**
     * As mesmas cores, calculadas para outro esquema: valem quando a pessoa troca o da página.
     *
     * @param array<string, mixed> $style já conferido por read()
     * @param array<string, mixed> $colors as cores do outro esquema
     * @param string $mark como a página é marcada quando o usa
     * @param array<string, array{url: string, small: string, focus: string}> $photos
     * @param array<string, mixed> $page
     */
    public static function recolor(array $style, array $colors, string $mark, array $photos = [], array $page = []): string
    {
        $s = $mark . ' ' . str_repeat('.' . self::name($style), 4);
        [$body, $after] = self::skin($s, $style, $colors, $photos, $page === [] ? $colors : $page);
        $body .= isset($style['border'], $style['border_color']) ? 'border-color:' . self::hex($style['border_color'], $colors) . ';' : '';

        return $body === '' ? '' : $s . '{' . $body . '}' . $after;
    }

    /**
     * @param array<string, mixed> $style já conferido por read()
     * @param array<string, mixed> $colors as cores desta página
     * @param array<string, array{url: string, small: string, focus: string}> $photos fotos de fundo já achadas na biblioteca
     * @param array<string, mixed> $page as cores depois do fundo que a página escolheu
     */
    public static function css(array $style, array $colors, array $photos = [], array $page = []): string
    {
        // Quatro vezes a mesma classe: o que a pessoa escolheu vale mais do que as regras de cada bloco.
        $s = str_repeat('.' . self::name($style), 4);
        $position = Data::str($style, 'position');
        [$body, $after] = self::skin($s, $style, $colors, $photos, $page === [] ? $colors : $page);
        if (isset($style['background'])) {
            $style += ['padding' => 'medium'];
        } elseif (isset($style['background_image'])) {
            $style += ['padding' => 'large'];
        }
        if ($position === 'floating') {
            // Sempre com fundo: ele passa por cima do resto da página.
            $body = ($body === '' ? 'background:var(--fundo);color:var(--texto);' : $body);
            $style += ['padding' => 'small', 'shadow' => 'medium', 'radius' => Data::str($style, 'corner') === 'bottom_bar' ? 'none' : 'medium'];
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
            'top_bar' => 'order:-1;position:sticky;top:var(--cabecalho-altura,0px);z-index:20;max-height:33vh;overflow:auto;',
            'floating' => self::floating(Data::str($style, 'corner', 'bottom_right')),
            default => '',
        } . '}' . self::band($s, $style) . (isset($style['radius']) ? "$s>*{border-radius:inherit;}" : '') . $after;
        if ($position === 'sticky') {
            // Só onde há colunas lado a lado: empilhado, ele cobriria o que vem depois.
            $css .= "@media (min-width: 64rem){{$s}{position:sticky;top:calc(var(--preso,0px) + 1rem);align-self:start;max-height:calc(100vh - var(--preso,0px) - 2rem);overflow:auto;}}";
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
            $css .= ':root{--barra:4.5rem;scroll-padding-top:calc(var(--barra) + 1rem);}' . $s . ':first-child+:is(.k-core-hero,.k-core-group,.k-core-cta,.k-core-layout:has(>.lateral-app)){margin-top:calc(var(--miolo-vao) * -1);}';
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
            'bottom_bar' => 'left:0;right:0;bottom:0;width:auto;max-width:none;padding-inline:var(--margem);padding-bottom:calc(0.75rem + env(safe-area-inset-bottom, 0px));',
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
        if (isset($style['min_height'])) {
            $out .= 'display:grid;grid-template-columns:minmax(0,1fr);align-content:center;min-height:calc(' . (self::HEIGHTS[Data::str($style, 'min_height')] ?? '0px') . ' - var(--preso,0px));';
        }
        $out .= isset($style['text_align']) ? 'text-align:' . Data::str($style, 'text_align') . ';' : '';
        $out .= isset($style['radius']) ? 'border-radius:' . ['none' => '0', 'small' => '4px', 'medium' => '12px', 'large' => '28px'][Data::str($style, 'radius')] . ';' : '';
        $out .= isset($style['shadow']) ? 'box-shadow:' . (self::SHADOWS[Data::str($style, 'shadow')] ?? 'none') . ';' : '';

        return $out;
    }

    /**
     * A folha de estilo já é só desta página: as regras valem para ela inteira, sem precisar de uma classe.
     *
     * @param array<string, mixed> $style já conferido por readPage()
     * @param array<string, mixed> $colors
     * @param string $mark só as cores, para quando a pessoa troca o esquema da página por este
     */
    public static function pageCss(array $style, array $colors, string $mark = ''): string
    {
        $stops = isset($style['background']) ? self::stops($style['background'], $colors) : [];
        $vars = $stops === [] ? '' : self::palette($stops, $stops[0], $style, $colors);
        if ($mark !== '') {
            return $vars === '' ? '' : "$mark:root:root{{$vars}}$mark body{background:" . self::paint($style['background'], $colors) . ';}';
        }
        $width = Data::str($style, 'width');
        $spacing = Data::str($style, 'spacing');
        $top = Data::str($style, 'top_space');
        $top = $top === '' ? '' : '--miolo-topo:' . Themes::topSpace($top) . ';';
        $vars .= ($width === '' ? '' : '--largura:' . (Themes::SHAPES['width'][$width] ?? '72rem') . ';') . ($spacing === '' ? '' : '--ritmo:' . (Themes::SHAPES['spacing'][$spacing] ?? '1') . ';') . $top;

        // Vem depois das cores da variante e vale mais do que elas. O topo vai também na grade do conteúdo: assim vale mais do que o do modelo desta página.
        return ($vars === '' ? '' : ":root:root:root{{$vars}}") . ($top === '' ? '' : ".miolo.miolo.miolo{{$top}}") . (isset($style['background']) ? 'body{background:' . self::paint($style['background'], $colors) . ';}' : '');
    }
}
