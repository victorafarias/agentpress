<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Color;
use AgentPress\Theme\Themes;

/**
 * O que o dono do site escolhe no aviso de cookies: textos, rótulos, lugar na tela, formato, botões e cores.
 * As regras da escolha não mudam aqui: aceitar e recusar têm o mesmo tamanho e ficam os dois à vista, todo botão se lê,
 * e as categorias opcionais começam desmarcadas.
 */
final class ConsentNotice
{
    public const TEXT = ['title' => '', 'description' => '', 'categories' => ['statistics' => '', 'marketing' => '', 'preferences' => ''], 'policy_link_label' => ''];
    public const LABELS = ['accept_all' => '', 'reject_all' => '', 'customize' => '', 'save' => ''];
    public const COLORS = ['background' => '', 'text' => '', 'muted' => '', 'border' => '', 'button_bg' => '', 'button_text' => '', 'accent' => ''];
    /** Vazio: as letras do tema, como as do resto da página. */
    public const FONTS = ['heading' => '', 'body' => ''];
    public const CARD = ['width' => 420, 'offset' => 16, 'mobile' => 'card'];
    public const MOBILE = ['card', 'full_width'];
    public const BUTTONS = ['order' => ['accept_all', 'reject_all', 'customize'], 'colors' => ['accept_all' => self::BUTTON, 'reject_all' => self::BUTTON, 'customize' => self::BUTTON]];
    public const BUTTON = ['background' => '', 'text' => '', 'border' => ''];
    /** Como cada botão se chama na página. */
    public const DECIDES = ['accept_all' => 'aceitar', 'reject_all' => 'recusar', 'customize' => 'escolher'];
    public const LAYOUTS = ['bar', 'card_bottom_right', 'card_bottom_left', 'modal_center'];
    public const SURFACES = ['auto', 'light', 'dark', 'custom'];
    private const LIMITS = ['title' => 120, 'description' => 1200, 'policy_link_label' => 80];
    private const CARD_LIMITS = ['width' => [320, 720], 'offset' => [0, 48]];
    private const MIN = 4.5;
    /** Quando o tema não tem um esquema do lado pedido. */
    private const NEUTRAL = [
        'light' => ['background' => '#ffffff', 'surface' => '#f2f2f3', 'text' => '#1b1c1f', 'text_soft' => '#55575d', 'line' => '#d9dadd', 'link' => '#1b1c1f'],
        'dark' => ['background' => '#17191d', 'surface' => '#23262b', 'text' => '#f4f5f6', 'text_soft' => '#b9bcc2', 'line' => '#3a3e45', 'link' => '#f4f5f6'],
    ];

    /**
     * O texto guardado, no formato de hoje. Até a 0.9.3 ele era só a descrição.
     *
     * @return array{title: string, description: string, categories: array{statistics: string, marketing: string, preferences: string}, policy_link_label: string}
     */
    public static function text(mixed $stored): array
    {
        $t = is_array($stored) ? Data::toMap($stored) : ['description' => Data::toStr($stored)];

        return [
            'title' => Data::str($t, 'title'), 'description' => Data::str($t, 'description'),
            'categories' => ['statistics' => Data::str($t, 'categories.statistics'), 'marketing' => Data::str($t, 'categories.marketing'), 'preferences' => Data::str($t, 'categories.preferences')], 'policy_link_label' => Data::str($t, 'policy_link_label'),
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
            return [false, 'use {"title", "description", "categories": {"statistics", "marketing", "preferences"}, "policy_link_label"}, all optional'];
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
            $c = self::hex($v);
            if ($c === null) {
                return [false, "$k: use #rrggbb, or \"\" for the color of the page"];
            }
            $out[$k] = $c;
        }

        return [true, $out];
    }

    /** Uma cor escolhida, "" para nenhuma, ou null se não for uma cor. */
    private static function hex(mixed $v): ?string
    {
        return $v === null || $v === '' ? '' : (is_string($v) && str_starts_with(trim($v), '#') ? Color::normalize($v) : null);
    }

    /**
     * Letras só do aviso, para o site que usa as próprias no CSS das páginas e deixa outras no tema. Valem para o aviso inteiro:
     * nenhum botão tem letra diferente da dos outros.
     *
     * @param array<string, mixed> $stored
     * @param array<string, mixed> $theme
     *
     * @return array{bool, mixed}
     */
    public static function readFonts(mixed $given, array $stored, array $theme): array
    {
        $in = $given === null || $given === [] ? self::FONTS : (is_array($given) ? Data::toMap($given) : null);
        if ($in === null || array_diff_key($in, self::FONTS) !== []) {
            return [false, 'use {"heading", "body"}, both optional'];
        }
        $known = [...array_keys(Themes::FONTS), ...array_map(strval(...), array_keys(Data::map($theme, 'fonts')))];
        $out = array_replace(self::FONTS, array_intersect_key($stored, self::FONTS));
        foreach ($in as $k => $v) {
            if ($v !== null && $v !== '' && !in_array($v, $known, true)) {
                return [false, "$k: use one of: " . implode(', ', $known) . '; or "" for the font of the theme. To add one, declare its file in "fonts" of theme_update'];
            }
            $out[$k] = $v ?? '';
        }

        return [true, $out];
    }

    /**
     * As famílias, para a página carregar também os arquivos delas.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $stored
     */
    public static function families(array $theme, array $stored): string
    {
        return implode(' ', array_map(static fn (string $k): string => Data::str($theme, 'fonts.' . Data::str($stored, $k) . '.family'), array_keys(self::FONTS)));
    }

    /**
     * Uma fonte que saiu do tema depois da escolha deixa de valer, e o aviso volta às letras do tema.
     *
     * @param array<string, mixed> $stored
     * @param array<string, array{string, string}> $fonts as declaradas no tema que esta página carrega
     */
    public static function fontCss(array $stored, string $assets, array $fonts): string
    {
        $css = '';
        $faces = [];
        foreach (['heading' => '--fonte-titulo:%s;', 'body' => '--fonte-texto:%s;font-family:var(--fonte-texto);'] as $k => $rule) {
            $name = Data::str($stored, $k);
            $own = $fonts[$name] ?? null;
            $font = $own ?? Themes::font($name, $assets);
            if ($font !== null) {
                $css .= sprintf($rule, $font[0]);
                $faces[] = $own === null ? $font[1] : '';
            }
        }

        return $css === '' ? '' : implode('', array_unique($faces)) . ".consentimento{{$css}}";
    }

    /** @return array{width: int, offset: int, mobile: string} */
    public static function card(mixed $stored): array
    {
        $c = array_replace(self::CARD, Data::toMap($stored));

        return ['width' => Data::int($c, 'width'), 'offset' => Data::int($c, 'offset'), 'mobile' => Data::str($c, 'mobile')];
    }

    /** @return array{bool, mixed} */
    public static function readCard(mixed $given, mixed $stored): array
    {
        $in = $given === null || $given === [] ? self::CARD : (is_array($given) ? Data::toMap($given) : null);
        if ($in === null || array_diff_key($in, self::CARD) !== []) {
            return [false, 'use {"width", "offset", "mobile"}, all optional'];
        }
        $out = self::card($stored);
        foreach (self::CARD_LIMITS as $k => [$min, $max]) {
            $v = $in[$k] ?? $out[$k];
            if (!is_int($v) || $v < $min || $v > $max) {
                return [false, "$k: use a whole number of pixels, from $min to $max"];
            }
            $out[$k] = $v;
        }
        $mobile = $in['mobile'] ?? $out['mobile'];
        if (!in_array($mobile, self::MOBILE, true)) {
            return [false, 'mobile: use one of: ' . implode(', ', self::MOBILE)];
        }

        return [true, ['mobile' => $mobile] + $out];
    }

    /** As medidas do cartão que não são as de sempre. */
    public static function cardCss(mixed $stored): string
    {
        $c = self::card($stored);
        $css = ($c['width'] === self::CARD['width'] ? '' : "--aviso-largura:{$c['width']}px;") . ($c['offset'] === self::CARD['offset'] ? '' : "--aviso-margem:{$c['offset']}px;");

        return $css === '' ? '' : ".consentimento-cartao{{$css}}";
    }

    /** @return array{order: list<string>, colors: array<string, array{background: string, text: string, border: string}>} */
    public static function buttons(mixed $stored): array
    {
        $b = Data::toMap($stored);
        $order = Data::strings($b, 'order');
        $colors = [];
        foreach (array_keys(self::BUTTONS['colors']) as $k) {
            $colors[$k] = ['background' => Data::str($b, "colors.$k.background"), 'text' => Data::str($b, "colors.$k.text"), 'border' => Data::str($b, "colors.$k.border")];
        }

        return ['order' => self::permutes($order) ? $order : self::BUTTONS['order'], 'colors' => $colors];
    }

    /** @return list<list<string>> as seis ordens que os três botões podem ter */
    public static function orders(): array
    {
        [$a, $b, $c] = self::BUTTONS['order'];

        return [[$a, $b, $c], [$b, $a, $c], [$a, $c, $b], [$b, $c, $a], [$c, $a, $b], [$c, $b, $a]];
    }

    /** @param array<array-key, mixed> $order */
    private static function permutes(array $order): bool
    {
        return array_is_list($order) && count($order) === count(self::BUTTONS['order']) && array_diff(self::BUTTONS['order'], array_filter($order, is_string(...))) === [];
    }

    /**
     * A ordem dos três botões e as cores de cada um. Muda só o que veio, e vazio volta ao que era.
     *
     * @return array{bool, mixed}
     */
    public static function readButtons(mixed $given, mixed $stored): array
    {
        if ($given === null || $given === []) {
            return [true, self::BUTTONS];
        }
        $names = implode(', ', self::BUTTONS['order']);
        $in = is_array($given) ? Data::toMap($given) : [];
        if ($in === [] || array_diff_key($in, self::BUTTONS) !== []) {
            return [false, 'use {"order", "colors"}, both optional'];
        }
        $out = self::buttons($stored);
        $order = $in['order'] ?? (array_key_exists('order', $in) ? self::BUTTONS['order'] : $out['order']);
        if (!is_array($order) || !self::permutes($order)) {
            return [false, "order: list $names once each, in the order you want. None can be left out"];
        }
        $out['order'] = array_values(array_map(Data::toStr(...), $order));
        if (array_key_exists('colors', $in)) {
            $colors = $in['colors'] ?? [];
            if (!is_array($colors) || array_diff_key($colors, self::BUTTONS['colors']) !== []) {
                return [false, "colors: use an object with $names, all optional"];
            }
            if ($colors === []) {
                $out['colors'] = self::BUTTONS['colors'];
            }
            foreach ($colors as $k => $own) {
                if (($own !== null && !is_array($own)) || array_diff_key($own ?? [], self::BUTTON) !== []) {
                    return [false, "colors.$k: use {\"background\", \"text\", \"border\"}, all optional, each one #rrggbb"];
                }
                if ($own === null || $own === []) {
                    $out['colors'][$k] = self::BUTTON;
                }
                foreach ($own ?? [] as $part => $v) {
                    $c = self::hex($v);
                    if ($c === null) {
                        return [false, "colors.$k.$part: use #rrggbb, or \"\" for the color of the other buttons"];
                    }
                    $out['colors'][$k][$part] = $c;
                }
            }
        }

        return [true, $out];
    }

    /**
     * Os esquemas de cor em que o aviso pode aparecer.
     *
     * @param array<string, mixed> $theme
     *
     * @return list<array<string, mixed>>
     */
    private static function bases(array $theme, string $surface): array
    {
        return $surface === 'auto' ? array_map(static fn (string $v): array => Themes::pageColors($theme, $v), ['', ...array_map(strval(...), array_keys(Data::map($theme, 'variants')))]) : [self::base($theme, $surface, '', [])];
    }

    /**
     * Pares de cor que não se leem, em qualquer esquema em que o aviso possa aparecer.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $colors
     * @param mixed $buttons como em consent.buttons
     *
     * @return list<array<string, mixed>>
     */
    public static function problems(array $theme, string $surface, array $colors, mixed $buttons = null): array
    {
        $colors = array_filter($colors, static fn (mixed $v): bool => $v !== '');
        if ($surface === 'custom' && !isset($colors['background'], $colors['text'])) {
            return [['field' => 'consent.colors', 'problem' => 'consent.surface "custom" needs at least background and text']];
        }
        $out = [];
        $say = static fn (string $back, float $ratio, string $near): string => "hard to read over $back (contrast " . round($ratio, 2) . ', needs ' . self::MIN . "). The nearest that works: $near" . ($surface === 'auto' ? '. With surface "auto", the notice also takes the colors of each page: set both colors of the pair, or use surface "custom"' : '');
        foreach (self::bases($theme, $surface) as $base) {
            $p = self::palette($base, $colors);
            foreach ($colors === [] ? [] : self::bad($p) as [$front, $back, $ratio, $near]) {
                $out["$front/$back"] ??= ['field' => 'consent.colors.' . $front, 'problem' => $say($back, $ratio, $near)];
            }
            foreach (self::unreadable(self::painted($p, $colors, $buttons)) as $k => [$ratio, $near]) {
                $out[$k] ??= ['field' => "consent.buttons.colors.$k.text", 'problem' => $say('the background of this button', $ratio, $near)];
            }
        }

        return array_values($out);
    }

    /**
     * Se aceitar e recusar saem com cores diferentes em algum esquema. Não é proibido, e quem cuida do site precisa saber o que isso custa.
     *
     * @param array<string, mixed> $theme
     * @param array<string, mixed> $colors
     */
    public static function uneven(array $theme, string $surface, array $colors, mixed $buttons): bool
    {
        $colors = array_filter($colors, static fn (mixed $v): bool => $v !== '');
        foreach (self::bases($theme, $surface) as $base) {
            $p = self::palette($base, $colors);
            $all = self::painted($p, $colors, $buttons) + array_fill_keys(array_keys(self::BUTTONS['colors']), ['background' => $p['button_bg'], 'text' => $p['button_text'], 'border' => $p['text']]);
            if ($all['accept_all'] !== $all['reject_all']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Os botões que têm cor própria, com o que cada um herda. O texto herdado que ninguém escolheu se ajusta ao fundo do botão.
     *
     * @param array{background: string, text: string, muted: string, border: string, button_bg: string, button_text: string, accent: string} $p
     * @param array<string, mixed> $colors as escolhidas pelo dono
     *
     * @return array<string, array{background: string, text: string, border: string}>
     */
    private static function painted(array $p, array $colors, mixed $buttons): array
    {
        $out = [];
        foreach (self::buttons($buttons)['colors'] as $k => $own) {
            if ($own !== self::BUTTON) {
                $bg = $own['background'] !== '' ? $own['background'] : $p['button_bg'];
                $inherits = isset($colors['button_text']) || Color::contrast($p['button_text'], $bg) >= self::MIN;
                $out[$k] = ['background' => $bg, 'text' => $own['text'] !== '' ? $own['text'] : ($inherits ? $p['button_text'] : self::best($bg)), 'border' => $own['border'] !== '' ? $own['border'] : $p['text']];
            }
        }

        return $out;
    }

    /**
     * @param array<string, array{background: string, text: string, border: string}> $painted
     *
     * @return array<string, array{float, string}> botão => contraste e o texto mais próximo que serve
     */
    private static function unreadable(array $painted): array
    {
        $out = [];
        foreach ($painted as $k => $b) {
            $ratio = Color::contrast($b['text'], $b['background']);
            if ($ratio < self::MIN) {
                $out[$k] = [$ratio, Color::nearest($b['text'], [$b['background']], self::MIN)];
            }
        }

        return $out;
    }

    private static function best(string $on): string
    {
        return Color::contrast('#ffffff', $on) >= Color::contrast('#000000', $on) ? '#ffffff' : '#000000';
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
        $text = Data::str($own, 'text', $fits(Data::str($base, 'text'), $bg) ? Data::str($base, 'text') : self::best($bg));
        $soft = static fn (string $k, string $from): string => Data::str($own, $k, $fits(Data::str($base, $from), $bg) ? Data::str($base, $from) : $text);
        $button = Data::str($own, 'button_bg', $bg);

        return [
            'background' => $bg, 'text' => $text, 'muted' => $soft('muted', 'text_soft'), 'border' => Data::str($own, 'border', isset($own['background']) ? $text : Data::str($base, 'line', $text)),
            'button_bg' => $button, 'button_text' => Data::str($own, 'button_text', $fits($text, $button) ? $text : self::best($button)), 'accent' => $soft('accent', 'link'),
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
     * @param mixed $buttons como em consent.buttons
     */
    public static function css(array $theme, string $surface, array $colors, string $variant, array $style = [], string $mark = '', mixed $buttons = null): string
    {
        $colors = array_filter($colors, static fn (mixed $v): bool => $v !== '');
        $follows = $surface === 'auto' && $colors === [];
        if ($follows && self::buttons($buttons)['colors'] === self::BUTTONS['colors']) {
            return '';
        }
        $base = self::base($theme, $surface, $variant, $style);
        $p = self::palette($base, $colors);
        if (self::bad($p) !== []) {
            // O tema mudou depois da escolha e as duas não combinam mais: vale o que se lê.
            $p = self::palette($base === [] ? self::NEUTRAL['light'] : $base, []);
            $colors = [];
        }
        $s = ltrim($mark . ' .consentimento');
        $each = '';
        $painted = self::painted($p, $colors, $buttons);
        // Uma página com fundo próprio pode tornar ilegível um botão que herda dela: aí nenhum fica com cor própria, para não sobrar só um.
        foreach (self::unreadable($painted) === [] ? $painted : [] as $k => $b) {
            $each .= "$s .consentimento-acoes [data-decidir=" . self::DECIDES[$k] . "]{--aviso-botao:{$b['background']};--aviso-botao-texto:{$b['text']};--aviso-botao-borda:{$b['border']};}";
        }
        $each .= $each === '' ? '' : "$s .consentimento-acoes button:hover{background:var(--aviso-botao,var(--fundo));text-decoration:underline;}";
        if ($follows) {
            return $each;
        }

        return "$s{--fundo:{$p['background']};--superficie:{$p['button_bg']};--texto:{$p['text']};--texto-suave:{$p['muted']};--linha:{$p['border']};--link:{$p['accent']};--aviso-botao:{$p['button_bg']};--aviso-botao-texto:{$p['button_text']};}$s .consentimento-acoes button:hover{text-decoration:underline;}$each";
    }
}
