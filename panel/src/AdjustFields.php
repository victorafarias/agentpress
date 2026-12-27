<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\ObjectStore;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Media\Media;
use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Icons;
use AgentPress\Theme\Themes;

/**
 * Os campos das telas de ajuste, feitos das mesmas listas que as ferramentas do agente aceitam.
 * Cada campo é { nome, tipo, rotulo, valor, opcoes, dica, falta }, e a macro m.item o desenha. "falta" marca o obrigatório.
 *
 * @phpstan-type Field array{nome: string, tipo: string, rotulo: string, valor: mixed, opcoes: array<array-key, string>, dica: string, proprio: string, falta: bool}
 */
final readonly class AdjustFields
{
    /** Blocos que o painel ajusta por dentro. O texto dos outros continua com o agente. */
    public const COMPONENTS = ['core/layout', 'core/nav', 'core/icon', 'core/redirect', 'core/form', 'core/dialog', 'core/theme-toggle', 'core/chat-demo'];
    /** Os que o painel também põe na página: não dependem de outro bloco para fazer sentido. */
    public const ADDABLE = ['core/redirect', 'core/form', 'core/nav', 'core/icon', 'core/theme-toggle', 'core/chat-demo'];
    /** De outros, só o que não é texto corrido: selos, notas, movimento e a versão para fundo escuro. Em items, por item já escrito. */
    private const PARTS = [
        'core/cards' => ['layout', 'speed', 'items' => ['badge', 'image_dark', 'icon_dark']],
        'core/pricing' => ['items' => ['badge']],
        'core/testimonials' => ['items' => ['rating']],
        'core/image' => ['image_dark'],
        'core/hero' => ['image_dark'],
    ];
    private const MAX_IMAGES = 100;
    private const OWN = '_propria';
    private const SIDE = ['tablet', 'phone'];
    private const BLANK_ROWS = 3;

    public function __construct(private Translator $t, private ObjectStore $store, private MediaLibrary $media)
    {
    }

    /**
     * @param array<array-key, string> $options
     *
     * @return Field
     */
    private function field(string $name, string $kind, string $label, mixed $value, array $options = [], string $own = '#ffffff'): array
    {
        $key = 'adjust.f_' . $label;

        return ['nome' => $name, 'tipo' => $kind, 'rotulo' => $this->t->t($key), 'valor' => $value, 'opcoes' => $options, 'dica' => $this->t->has("adjust.d_$label") ? $this->t->t("adjust.d_$label") : '', 'proprio' => $own, 'falta' => false];
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, string>
     */
    private function options(array $values, string $family, bool $empty = true): array
    {
        $out = $empty ? ['' => $this->t->t('adjust.v_default')] : [];
        foreach ($values as $v) {
            $key = $this->t->has("adjust.v_{$family}_$v") ? "adjust.v_{$family}_$v" : "adjust.v_$v";
            $out[$v] = $this->t->has($key) ? $this->t->t($key) : str_replace('-', ' : ', $v);
        }

        return $out;
    }

    /** @return Field cor do tema, ou uma própria escolhida na paleta do navegador */
    private function color(string $name, string $label, mixed $value, string $none): array
    {
        $value = Data::toStr($value);
        $options = ['' => $this->t->t($none)];
        foreach (Themes::COLORS as $c) {
            $options[$c] = $this->t->t('design.color_' . $c);
        }
        $own = str_starts_with($value, '#');

        return $this->field($name, 'color', $label, $own ? self::OWN : $value, $options + [self::OWN => $this->t->t('adjust.v_own_color')], $own ? $value : '#ffffff');
    }

    /**
     * @param array<string, mixed> $style
     *
     * @return list<Field>
     */
    private function background(string $at, array $style): array
    {
        $bg = $style['background'] ?? '';
        $gradient = is_array($bg) ? $bg : [];

        return [
            $this->color($at . '[background]', 'background', $gradient === [] ? $bg : $gradient['from'] ?? '', 'adjust.v_no_background'),
            $this->color($at . '[background_to]', 'background_to', $gradient['to'] ?? '', 'adjust.v_no_gradient'),
            $this->field($at . '[angle]', 'number', 'angle', $gradient['angle'] ?? 180, ['min' => '0', 'max' => '360']),
            $this->field($at . '[radial]', 'check', 'radial', ($gradient['shape'] ?? '') === 'radial'),
            $this->color($at . '[text]', 'text_color', $style['text'] ?? '', 'adjust.v_auto_text'),
        ];
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, mixed> fundo e cor do texto, no formato das ferramentas
     */
    private static function readBackground(array $post): array
    {
        $from = self::readColor($post, 'background');
        $to = self::readColor($post, 'background_to');
        $bg = $from === '' || $to === '' ? $from : ['from' => $from, 'to' => $to] + (Data::str($post, 'radial') === '1' ? ['shape' => 'radial'] : ['angle' => (int) Data::str($post, 'angle', '180')]);

        return array_filter(['background' => $bg, 'text' => $from === '' ? '' : self::readColor($post, 'text')], static fn (mixed $v): bool => $v !== '');
    }

    /** @param array<string, mixed> $post */
    private static function readColor(array $post, string $name): string
    {
        $v = Data::str($post, $name);

        return $v === self::OWN ? Data::str($post, $name . self::OWN) : $v;
    }

    /**
     * A aparência de uma página.
     *
     * @param array<string, mixed> $p
     *
     * @return array<string, list<Field>> grupo => campos
     */
    public function page(array $p): array
    {
        $variants = array_map(strval(...), array_keys(Data::map(Themes::of($this->store), 'variants')));
        $style = Data::map($p, 'page_style');
        $out = ['frame' => [
            $this->field('theme_variant', 'select', 'theme_variant', Data::str($p, 'theme_variant'), ['' => $this->t->t('adjust.v_site_colors')] + array_combine($variants, $variants)),
            $this->field('hide_header', 'check', 'hide_header', Data::bool($p, 'hide_header')),
            $this->field('hide_footer', 'check', 'hide_footer', Data::bool($p, 'hide_footer')),
            $this->field('canvas_mode', 'check', 'canvas_mode', Data::bool($p, 'canvas_mode')),
        ], 'page_style' => $this->background('page_style', $style), 'seo' => [
            $this->field('seo_title', 'text', 'seo_title', Data::str($p, 'seo.title')),
            $this->field('title_exact', 'check', 'title_exact', Data::bool($p, 'seo.title_exact')),
            $this->field('noindex', 'check', 'noindex', Data::bool($p, 'seo.noindex')),
            $this->field('nofollow', 'check', 'nofollow', Data::bool($p, 'seo.nofollow')),
            $this->field('canonical', 'text', 'canonical', Data::str($p, 'seo.canonical')),
            $this->field('structured_data', 'textarea', 'structured_data', self::jsonText(Data::map($p, 'seo')['structured_data'] ?? null)),
            $this->field('emit_schema_on_noindex', 'check', 'emit_schema_on_noindex', Data::bool($p, 'seo.emit_schema_on_noindex')),
        ]];
        foreach (BlockStyle::PAGE as $k => $values) {
            $out['page_style'][] = $this->field("page_style[$k]", 'select', "page_$k", Data::str($style, $k), $this->options($values, "page_$k"));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, mixed> o que content_update recebe
     */
    public function readPage(array $post): array
    {
        $style = Data::map($post, 'page_style');

        return [
            'theme_variant' => Data::str($post, 'theme_variant'), 'hide_header' => Data::str($post, 'hide_header') === '1', 'hide_footer' => Data::str($post, 'hide_footer') === '1', 'canvas_mode' => Data::str($post, 'canvas_mode') === '1',
            'page_style' => self::readBackground($style) + self::chosen($style, array_keys(BlockStyle::PAGE)),
            'seo' => [
                'title' => Data::str($post, 'seo_title'), 'title_exact' => Data::str($post, 'title_exact') === '1', 'noindex' => Data::str($post, 'noindex') === '1', 'nofollow' => Data::str($post, 'nofollow') === '1', 'canonical' => Data::str($post, 'canonical'),
                'structured_data' => self::readJson(Data::str($post, 'structured_data')), 'emit_schema_on_noindex' => Data::str($post, 'emit_schema_on_noindex') === '1',
            ],
        ];
    }

    /** O valor guardado, ou o texto como a pessoa o escreveu, quando não era JSON. */
    public static function jsonText(mixed $v): string
    {
        return is_string($v) ? $v : ($v === null || $v === [] ? '' : Json::encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** Em branco é nada. O que não é JSON volta como texto, para a conferência recusar e a tela mostrar de novo. */
    public static function readJson(string $text): mixed
    {
        $text = trim($text);
        $v = $text === '' ? null : json_decode($text, true, 32);

        return $text === '' || is_array($v) ? $v : $text;
    }

    /**
     * @param array<string, mixed> $post
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private static function chosen(array $post, array $names): array
    {
        $out = [];
        foreach ($names as $k) {
            if (Data::str($post, $k) !== '') {
                $out[$k] = Data::str($post, $k);
            }
        }

        return $out;
    }

    /**
     * O estilo de um bloco, em grupos.
     *
     * @param array<string, mixed> $style
     *
     * @return array<string, list<Field>>
     */
    public function style(array $style, bool $top, bool $inColumns, string $component = ''): array
    {
        if ($component === 'core/dialog') {
            return [];
        }
        $pick = function (mixed $k, array $from, string $at) use ($top, $inColumns): array {
            $k = Data::toStr($k);
            $values = BlockStyle::OPTIONS[$k];
            if ($k === 'position') {
                $values = $at !== 'style' ? ['normal'] : array_values(array_filter($values, static fn (string $v): bool => $v !== 'normal' && ($v === 'sticky' ? $inColumns : $top)));
            }

            return $this->field("{$at}[$k]", 'select', $k, Data::str(Data::toMap($from), $k), $this->options($values, $k));
        };
        /**
         * @param list<string> $names
         * @param array<string, mixed> $from
         *
         * @return list<Field>
         */
        $all = static function (array $names, array $from, string $at) use ($pick): array {
            $out = [];
            foreach ($names as $k) {
                $out[] = $pick($k, $from, $at);
            }

            return $out;
        };
        $place = $top || $inColumns ? ['position'] : [];
        $out = [
            'surface' => $this->background('style', $style),
            ...(in_array($component, BlockStyle::PHOTO, true) ? ['photo' => $this->photo(Data::map($style, 'background_image'))] : []),
            'space' => $all(['width', 'max_width', 'content_width', 'align', 'text_align', 'padding', 'margin_top', 'margin_bottom', 'min_height'], $style, 'style'),
            'edge' => [...$all(['border', 'border_sides'], $style, 'style'), $this->color('style[border_color]', 'border_color', $style['border_color'] ?? '', 'adjust.v_line_color'), ...$all(['radius', 'shadow'], $style, 'style')],
            'place' => [...$all([...$place, ...($top ? ['corner', 'appear', 'backdrop_blur'] : [])], $style, 'style'), $this->field('style[hide_on]', 'checks', 'hide_on', Data::strings($style, 'hide_on'), $this->options(BlockStyle::SCREENS, 'screen', false))],
        ];
        foreach (self::SIDE as $screen) {
            $out[$screen] = $all(['padding', 'text_align', 'align', 'max_width', 'margin_top', 'margin_bottom', ...$place], Data::map($style, $screen), "style[$screen]");
        }

        return $out;
    }

    /**
     * Foto de fundo e a cor sobre ela.
     *
     * @param array<string, mixed> $photo
     *
     * @return list<Field>
     */
    private function photo(array $photo): array
    {
        $over = Data::get($photo, 'overlay.color') ?? '#000000';
        $gradient = is_array($over) ? $over : [];
        $now = Data::str($photo, 'media');

        return [
            $this->field('style[photo]', 'select', 'photo', $now, $this->images($now)),
            $this->color('style[photo_over]', 'photo_over', $gradient === [] ? $over : $gradient['from'] ?? '', 'adjust.v_black'),
            $this->color('style[photo_to]', 'background_to', $gradient['to'] ?? '', 'adjust.v_no_gradient'),
            $this->field('style[photo_opacity]', 'number', 'photo_opacity', Data::int($photo, 'overlay.opacity', 60), ['min' => '0', 'max' => '100']),
            $this->field('style[photo_position]', 'select', 'photo_position', Data::str($photo, 'position'), $this->options(BlockStyle::PHOTO_POSITIONS, 'photo')),
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    private static function readPhoto(array $post, array $before): array
    {
        if (Data::str($post, 'photo') === '') {
            return [];
        }
        $from = self::readColor($post, 'photo_over');
        $from = $from === '' ? '#000000' : $from;
        $to = self::readColor($post, 'photo_to');
        $old = Data::get($before, 'overlay.color');

        return ['media' => Data::str($post, 'photo'), 'overlay' => ['color' => $to === '' ? $from : ['from' => $from, 'to' => $to] + (is_array($old) ? $old : []), 'opacity' => (int) Data::str($post, 'photo_opacity', '60')]] + self::chosen(['position' => Data::str($post, 'photo_position')], ['position']);
    }

    /** @return array<string, string> as imagens da biblioteca, das mais novas para as mais antigas */
    public function images(string $now): array
    {
        $out = ['' => $this->t->t('adjust.v_no_image')];
        $rows = $this->media->search('', 'image', self::MAX_IMAGES, 0)['rows'];
        $own = $now === '' || in_array($now, array_map(static fn (Media $m): string => $m->publicId, $rows), true) ? null : $this->media->find($now);
        foreach ([...($own === null ? [] : [$own]), ...$rows] as $m) {
            $out[$m->publicId] = $m->fileName . ($m->alt === '' ? '' : ': ' . Text::excerpt($m->alt, 50));
        }

        return $out;
    }

    /**
     * O que a tela não mostra (bordas só no celular, por exemplo) continua como o agente deixou.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    public function readStyle(array $post, array $before): array
    {
        $out = self::readBackground($post) + self::chosen($post, array_keys(BlockStyle::OPTIONS));
        $line = self::readColor($post, 'border_color');
        $out += $line === '' ? [] : ['border_color' => $line];
        if (($out['position'] ?? '') !== 'floating') {
            unset($out['corner'], $out['appear']);
        }
        if (($out['position'] ?? '') !== 'top_bar') {
            unset($out['backdrop_blur']);
        }
        $photo = self::readPhoto($post, Data::map($before, 'background_image'));
        if ($photo !== []) {
            // A foto vale no lugar do fundo: as duas juntas não têm como ser conferidas.
            unset($out['background']);
            $out = ['background_image' => $photo] + (self::readColor($post, 'text') === '' ? [] : ['text' => self::readColor($post, 'text')]) + $out;
        }
        $out['hide_on'] = Data::strings($post, 'hide_on');
        foreach (self::SIDE as $screen) {
            $shown = ['padding' => 1, 'text_align' => 1, 'align' => 1, 'max_width' => 1, 'margin_top' => 1, 'margin_bottom' => 1, 'position' => 1];
            $out[$screen] = self::chosen(Data::map($post, $screen), array_keys(BlockStyle::OPTIONS)) + array_diff_key(Data::map($before, $screen), $shown);
        }

        return array_filter($out, static fn (mixed $v): bool => $v !== []);
    }

    /**
     * As partes do esquema que esta tela mostra.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, array<string, mixed>> campo => esquema dele, com só as colunas que valem
     */
    private static function shown(string $component, array $schema): array
    {
        $all = Data::map($schema, 'properties');
        if (in_array($component, self::COMPONENTS, true)) {
            return array_map(Data::toMap(...), $all);
        }
        $out = [];
        foreach (self::PARTS[$component] ?? [] as $k => $part) {
            $name = is_array($part) ? (string) $k : $part;
            $s = Data::toMap($all[$name] ?? []);
            if (is_array($part)) {
                $s['items'] = ['properties' => array_intersect_key(Data::map($s, 'items.properties'), array_flip($part))] + Data::map($s, 'items');
            }
            $out[$name] = $s;
        }

        return $out;
    }

    /** O texto deste bloco continua com o agente: a tela mostra só parte dele. */
    public static function partly(string $component): bool
    {
        return !in_array($component, self::COMPONENTS, true);
    }

    /**
     * Os campos de um dos blocos que o painel ajusta, feitos do esquema dele.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $props
     *
     * @return list<Field>
     */
    public function props(string $component, array $schema, array $props): array
    {
        $out = [];
        foreach (self::shown($component, $schema) as $k => $s) {
            $family = basename($component) . '_' . $k;
            if (Data::str($s, 'type') === 'object' && Data::str($s, 'kind') === '') {
                foreach (Data::map($s, 'properties') as $sub => $part) {
                    $out[] = $this->one("props[$k][$sub]", $sub, Data::toMap($part), Data::get($props, "$k.$sub"), "{$k}_$sub");
                }
                continue;
            }
            if (Data::str($s, 'type') === 'array' && Data::str($s, 'items.type') === 'object') {
                $field = $this->rows("props[$k]", $this->t->has("adjust.f_$family") ? $family : $k, Data::maps($props, $k), Data::map($s, 'items.properties'), self::partly($component));
                if ($field['valor'] === []) {
                    continue;
                }
            } else {
                $field = $this->one("props[$k]", $k, $s, $props[$k] ?? null, $family);
            }
            $out[] = ['falta' => !self::partly($component) && in_array($k, Data::strings($schema, 'required'), true)] + $field;
        }

        return $out;
    }

    /**
     * Um campo da tela, feito do esquema de uma propriedade.
     *
     * @param array<string, mixed> $s
     *
     * @return Field
     */
    private function one(string $name, string $k, array $s, mixed $v, string $family): array
    {
        $label = $this->t->has("adjust.f_$family") ? $family : $k;
        $type = Data::str($s, 'type');
        $kind = Data::str($s, 'kind');
        $text = Data::toStr($v);

        return match (true) {
            $type === 'boolean' => $this->field($name, 'check', $label, $v ?? ($s['default'] ?? false)),
            $type === 'integer' => $this->field($name, 'number', $label, $v ?? ($s['default'] ?? ''), ['min' => Data::toStr($s['minimum'] ?? ''), 'max' => Data::toStr($s['maximum'] ?? '')]),
            $type === 'number' => $this->field($name, 'select', $label, $text, $this->steps($s)),
            isset($s['enum']) => $this->field($name, 'select', $label, $v ?? ($s['default'] ?? ''), $this->options(Data::strings($s, 'enum'), $family, false)),
            $type === 'array' && self::lines($s) => $this->field($name, 'textarea', $label, implode("\n", is_array($v) ? array_map(Data::toStr(...), $v) : [])),
            $type === 'array' => $this->field($name, 'text', $label, implode(', ', is_array($v) ? array_map(Data::toStr(...), $v) : [])),
            $kind === 'param_map' => $this->field($name, 'textarea', $label, self::mapText(Data::toMap($v))),
            $kind === 'media' => $this->field($name, 'select', $label, $text, $this->images($text)),
            $kind === 'icon', $k === 'icon', $k === 'menu', $k === 'form' => $this->field($name, 'select', $label, $text !== '' ? $text : Data::str($s, 'default'), $this->names($kind === 'icon' ? 'icon' : $k, $text)),
            $kind === 'richtext' => $this->field($name, 'textarea', $label, self::plain($text)),
            default => $this->field($name, Data::int($s, 'maxLength') > 200 && $kind === '' ? 'textarea' : 'text', $label, $text),
        };
    }

    /**
     * O que veio de um campo, no tipo que o esquema pede. Null é "em branco".
     *
     * @param array<string, mixed> $s
     */
    private static function read(array $s, mixed $posted): mixed
    {
        $v = trim(Data::toStr($posted));
        $type = Data::str($s, 'type');

        return match (true) {
            $type === 'boolean' => $v === '1',
            $type === 'integer' => preg_match('/^\d{1,6}$/D', $v) === 1 ? (int) $v : null,
            $type === 'number' => is_numeric($v) ? $v + 0 : null,
            $type === 'array' => array_values(array_filter(array_map(trim(...), preg_split(self::lines($s) ? '/\R/' : '/[\s,;]+/', $v) ?: []), static fn (string $x): bool => $x !== '')) ?: null,
            Data::str($s, 'kind') === 'param_map' => self::readMap($v) ?: null,
            Data::str($s, 'kind') === 'richtext' => self::rich($v),
            default => $v,
        };
    }

    /** @param array<string, mixed> $s frases vão uma por linha; nomes curtos, separados por vírgula */
    private static function lines(array $s): bool
    {
        return Data::int($s, 'items.maxLength') > 60;
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<array-key, string> de meio em meio
     */
    private function steps(array $s): array
    {
        $out = ['' => $this->t->t('adjust.v_no_rating')];
        for ($n = Data::float($s, 'minimum', 0.5); $n <= Data::float($s, 'maximum', 5); $n += 0.5) {
            $out[(string) $n] = Formatter::number($n, $this->t->locale(), fmod($n, 1) === 0.0 ? 0 : 1);
        }

        return $out;
    }

    /** @param array<string, mixed> $map */
    public static function mapText(array $map): string
    {
        return implode("\n", array_map(static fn (string $k, mixed $v): string => $k . '=' . Data::toStr($v), array_map(strval(...), array_keys($map)), $map));
    }

    /** @return array<string, string> "referrer=oppref={oppref}", uma por linha */
    public static function readMap(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            [$k, $v] = explode('=', trim($line), 2) + ['', ''];
            $out[trim($k)] = trim($v);
        }

        return $out;
    }

    /** Texto simples para quem não escreve HTML. O que tem mais do que parágrafos aparece como está. */
    private static function plain(string $html): string
    {
        return preg_match('#^\s*(<p>[^<]*</p>\s*)*$#D', $html) === 1 ? trim(html_entity_decode((string) preg_replace('#\s*</p>\s*#', "\n\n", str_replace('<p>', '', $html)), ENT_QUOTES | ENT_HTML5)) : $html;
    }

    private static function rich(string $text): string
    {
        return $text === '' || str_contains($text, '<') ? $text : implode('', array_map(static fn (string $p): string => '<p>' . htmlspecialchars(trim($p), ENT_NOQUOTES) . '</p>', preg_split('/\R{2,}/', $text) ?: []));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $schema
     * @param bool $fixed só as linhas que já existem, cada uma com o nome dela
     *
     * @return Field
     */
    private function rows(string $name, string $label, array $rows, array $schema, bool $fixed = false): array
    {
        $list = $titles = [];
        for ($i = 0; $i < count($rows) + ($fixed ? 0 : self::BLANK_ROWS); ++$i) {
            $row = $rows[$i] ?? [];
            $list[] = array_values(array_map(
                fn (string $k, mixed $s): array => $this->one("{$name}[$i][$k]", $k, Data::toMap($s), $row[$k] ?? null, "items_$k"),
                array_map(strval(...), array_keys($schema)),
                $schema,
            ));
            if ($fixed) {
                $titles[$i] = Text::excerpt(Data::str($row, 'title', Data::str($row, 'name', Data::str($row, 'author'))), 80);
            }
        }

        return $this->field($name, 'rows', $label, $list, $titles);
    }

    /** @return array<string, string> */
    private function names(string $kind, string $now): array
    {
        $all = $kind === 'icon' ? Icons::names($this->store) : array_map(strval(...), array_keys($this->store->all($kind)));
        $labels = $kind === 'icon' ? $this->store->all('icon') : $this->store->all($kind);
        $out = ['' => $this->t->t('adjust.v_no_' . $kind)];
        foreach (array_unique([...$all, ...($now === '' ? [] : [$now])]) as $n) {
            $out[$n] = Data::str($labels[$n] ?? [], 'name', $n);
        }

        return $out;
    }

    /**
     * Só o que mudou do padrão, ou já estava gravado, vai para o bloco. O que a tela não mostra não é tocado.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    public function readProps(string $component, array $post, array $schema, array $before): array
    {
        $out = $before;
        foreach (self::shown($component, $schema) as $k => $s) {
            $type = Data::str($s, 'type');
            if ($type === 'object' && Data::str($s, 'kind') === '') {
                $v = array_filter(array_map(static fn (mixed $x): string => trim(Data::toStr($x)), Data::map($post, $k)), static fn (string $x): bool => $x !== '');
            } elseif ($type === 'array' && Data::str($s, 'items.type') === 'object') {
                $v = self::readRows(Data::map($post, $k), Data::map($s, 'items.properties'), self::partly($component) ? Data::maps($before, $k) : null);
            } else {
                $v = self::read($s, $post[$k] ?? '');
            }
            if ($v === null || $v === '' || $v === [] || (!array_key_exists($k, $before) && $v === ($s['default'] ?? ($type === 'boolean' ? false : null)))) {
                unset($out[$k]);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $rows
     * @param array<string, mixed> $schema
     * @param list<array<string, mixed>>|null $old os itens de antes, quando a tela mostra só parte de cada um
     *
     * @return list<array<string, mixed>> sem as linhas deixadas em branco
     */
    private static function readRows(array $rows, array $schema, ?array $old): array
    {
        $out = [];
        foreach ($old ?? $rows as $i => $row) {
            $posted = Data::map($rows, (string) $i);
            $new = $old === null ? [] : Data::toMap($row);
            $filled = $old !== null;
            foreach ($schema as $k => $s) {
                $v = self::read(Data::toMap($s), $posted[$k] ?? '');
                if ($v === null || $v === '' || $v === false) {
                    unset($new[$k]);
                    continue;
                }
                $new[$k] = $v;
                // Só o ícone escolhido não faz uma linha.
                $filled = $filled || !str_starts_with((string) $k, 'icon');
            }
            if ($filled) {
                $out[] = $new;
            }
        }

        return $out;
    }

    /**
     * O que muda conforme de onde a pessoa veio: textos por parâmetro do endereço e campanha nos links.
     *
     * @param array<string, mixed> $b
     * @param array<string, mixed> $def
     *
     * @return list<Field>
     */
    public function visit(array $b, array $def): array
    {
        $out = [$this->field('visit[keep_campaign]', 'check', 'visit_campaign', Data::bool($b, 'keep_campaign'))];
        $texts = self::texts($def);
        if ($texts === []) {
            return $out;
        }
        $names = ['' => $this->t->t('adjust.v_choose')];
        foreach (array_keys($texts) as $k) {
            $family = basename(Data::str($def, 'handle')) . '_' . $k;
            $names[$k] = $this->t->has("adjust.f_$family") ? $this->t->t("adjust.f_$family") : ($this->t->has("adjust.f_$k") ? $this->t->t("adjust.f_$k") : $k);
        }
        $rows = [];
        foreach (Data::map($b, 'by_param.cases') as $value => $changes) {
            foreach (array_intersect_key(Data::toMap($changes), $texts) as $k => $v) {
                $rows[] = [(string) $value, (string) $k, self::plain(Data::toStr($v))];
            }
        }
        $list = [];
        for ($i = 0; $i < count($rows) + self::BLANK_ROWS; ++$i) {
            [$value, $k, $text] = $rows[$i] ?? ['', '', ''];
            $list[] = [$this->field("visit[rows][$i][value]", 'text', 'visit_value', $value), $this->field("visit[rows][$i][prop]", 'select', 'visit_prop', $k, $names), $this->field("visit[rows][$i][text]", 'textarea', 'visit_text', $text)];
        }

        return [...$out, $this->field('visit[param]', 'text', 'visit_param', Data::str($b, 'by_param.param')), $this->field('visit[rows]', 'rows', 'visit_rows', $list)];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $b
     * @param array<string, mixed> $def
     *
     * @return array<string, mixed> {param, cases}, ou vazio
     */
    public function readVisit(array $post, array $b, array $def): array
    {
        $param = trim(Data::str($post, 'param'));
        $texts = self::texts($def);
        // Uma troca que a tela não mostra, como a de um botão, continua como o agente deixou.
        $cases = array_map(static fn (mixed $c): array => array_diff_key(Data::toMap($c), $texts), Data::map($b, 'by_param.cases'));
        foreach (Data::map($post, 'rows') as $r) {
            $r = Data::toMap($r);
            [$value, $k] = [trim(Data::str($r, 'value')), Data::str($r, 'prop')];
            if ($value !== '' && isset($texts[$k])) {
                $cases[$value][$k] = self::read($texts[$k], Data::str($r, 'text'));
            }
        }
        $cases = array_filter($cases, static fn (array $c): bool => $c !== []);

        return $param === '' || $cases === [] ? [] : ['param' => $param, 'cases' => $cases];
    }

    /**
     * @param array<string, mixed> $def
     *
     * @return array<string, array<string, mixed>> os textos de um bloco que podem mudar por parâmetro
     */
    private static function texts(array $def): array
    {
        if (($def['container'] ?? false) === true || Data::str($def, 'handle') === 'core/redirect') {
            return [];
        }

        return array_filter(array_diff_key(array_map(Data::toMap(...), Data::map($def, 'schema.properties')), ['form' => 1, 'menu' => 1, 'question_param' => 1]), static fn (array $s): bool => Data::str($s, 'type') === 'string' && !isset($s['enum']) && in_array(Data::str($s, 'kind'), ['', 'richtext'], true));
    }
}
