<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\ObjectStore;
use AgentPress\Content\Types;
use AgentPress\I18n\Translator;
use AgentPress\Media\Media;
use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Frame;
use AgentPress\Theme\Templates;
use AgentPress\Theme\Themes;

/**
 * Os campos das telas de ajuste, feitos das mesmas listas que as ferramentas do agente aceitam.
 * Cada campo é { nome, tipo, rotulo, valor, opcoes, dica, falta }, e a macro m.item o desenha. "falta" marca o obrigatório.
 *
 * @phpstan-type Field array{nome: string, tipo: string, rotulo: string, valor: mixed, opcoes: array<array-key, string>, dica: string, proprio: string, falta: bool}
 */
final readonly class AdjustFields
{
    /** Os que o painel também põe na página: não dependem de outro bloco para fazer sentido. */
    public const ADDABLE = ['core/redirect', 'core/form', 'core/nav', 'core/icon', 'core/theme-toggle', 'core/chat-demo'];
    private const MAX_IMAGES = 100;
    private const OWN = '_propria';
    private const SIDE = ['tablet', 'phone'];
    /** As partes de shape que a tela mostra juntas, porque dizem como toda página começa. */
    private const HEADER = ['header', 'header_position', 'top_space'];

    public function __construct(private Translator $t, private ObjectStore $store, private MediaLibrary $media, private Types $types)
    {
    }

    /**
     * @param array<array-key, string> $options
     *
     * @return Field
     */
    public function field(string $name, string $kind, string $label, mixed $value, array $options = [], string $own = '#ffffff'): array
    {
        $key = 'adjust.f_' . $label;

        return ['nome' => $name, 'tipo' => $kind, 'rotulo' => $this->t->t($key), 'valor' => $value, 'opcoes' => $options, 'dica' => $this->t->has("adjust.d_$label") ? $this->t->t("adjust.d_$label") : '', 'proprio' => $own, 'falta' => false];
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, string>
     */
    public function options(array $values, string $family, bool $empty = true): array
    {
        $out = $empty ? ['' => $this->t->t('adjust.v_default')] : [];
        foreach ($values as $v) {
            $key = $this->t->has("adjust.v_{$family}_$v") ? "adjust.v_{$family}_$v" : "adjust.v_$v";
            $out[$v] = $this->t->has($key) ? $this->t->t($key) : str_replace('-', ' : ', $v);
        }

        return $out;
    }

    /**
     * @param list<string> $colors
     * @param array<string, string> $more o que mais vale como cor neste campo
     *
     * @return Field cor do tema, ou uma própria escolhida na paleta do navegador
     */
    private function color(string $name, string $label, mixed $value, string $none, array $colors = Themes::COLORS, array $more = []): array
    {
        $value = Data::toStr($value);
        $options = ['' => $this->t->t($none)] + $more;
        foreach ($colors as $c) {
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
     * O cabeçalho e o espaço acima do conteúdo, no site inteiro.
     *
     * @param array<string, mixed> $shape
     *
     * @return list<Field>
     */
    public function header(array $shape): array
    {
        $out = [];
        foreach (self::HEADER as $k) {
            $out[] = $this->field($k, 'select', $k, Data::str($shape, $k), $this->options(Themes::shapes()[$k] ?? [], $k, false));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, string>
     */
    public function readHeader(array $post): array
    {
        return self::chosen($post, self::HEADER);
    }

    /**
     * Os tipos de página que podem ter cabeçalho e topo próprios, pelo nome que a pessoa conhece.
     *
     * @return array<string, string>
     */
    public function kinds(): array
    {
        $out = [];
        foreach (array_diff(Templates::BASE, ['layout']) as $name) {
            $out[$name] = $this->t->t('adjust.v_template_' . $name);
        }
        foreach ($this->types->all() as $handle => $type) {
            if (!$this->types->isCore($handle)) {
                $out['entry:' . $handle] = $this->t->t('adjust.v_template_items', ['name' => Data::str($type, 'label_plural')]);
            }
            if (Data::bool($type, 'archive')) {
                $out['archive:' . $handle] = $this->t->t('adjust.v_template_list', ['name' => Data::str($type, 'label_plural')]);
            }
        }
        foreach (array_keys($this->store->all('template')) as $name) {
            $name = (string) $name;
            if (str_starts_with($name, 'custom-')) {
                $out[$name] = $this->t->t('adjust.v_template_own', ['name' => substr($name, 7)]);
            }
        }

        return $out;
    }

    /**
     * O cabeçalho e o topo de um tipo de página. Em branco, vale o do site.
     *
     * @param array<string, mixed> $own
     *
     * @return list<Field>
     */
    public function template(array $own): array
    {
        $out = [];
        foreach (Frame::PER_TEMPLATE as $k) {
            $out[] = ['dica' => ''] + $this->field("proprio[$k]", 'select', $k, Data::str($own, $k), ['' => $this->t->t('adjust.v_as_site')] + $this->options(Themes::shapes()[$k] ?? [], $k, false));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, string|null> no formato de theme_update: o que está em branco sai do tema
     */
    public function readTemplate(array $post): array
    {
        return self::chosen($post, Frame::PER_TEMPLATE) + array_fill_keys(Frame::PER_TEMPLATE, null);
    }

    /**
     * O botão que reabre o aviso de cookies.
     *
     * @param array<string, mixed> $button
     *
     * @return list<Field>
     */
    public function cookieButton(array $button): array
    {
        $button = array_replace(Frame::BUTTON, $button);
        $out = [];
        foreach (Frame::CHOICES as $k => $values) {
            $out[] = $this->field("cookie[$k]", 'select', "cookie_$k", Data::str($button, $k), $this->options($values, "cookie_$k", false));
        }
        // O texto vale também no link do rodapé: fica logo depois do lugar, e aparece sempre.
        array_splice($out, 1, 0, [$this->field('cookie[label]', 'text', 'cookie_label', Data::str($button, 'label'), ['maxlength' => (string) Frame::MAX_LABEL])]);
        $back = Data::str($button, 'background');
        $out[] = $this->color('cookie[background]', 'cookie_background', $back === Frame::BUTTON['background'] ? '' : $back, 'adjust.v_as_buttons', array_values(array_diff(Frame::backgrounds(), [Frame::BUTTON['background']])), [Frame::CLEAR => $this->t->t('adjust.v_clear')]);
        foreach (Frame::LIMITS as $k => $max) {
            $out[] = $this->field("cookie[$k]", 'number', "cookie_$k", $button[$k] ?? '', ['min' => '0', 'max' => (string) $max]);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $post
     *
     * @return array<string, mixed> no formato de theme_update
     */
    public function readCookieButton(array $post): array
    {
        $out = self::chosen($post, array_keys(Frame::CHOICES));
        $back = self::readColor($post, 'background');
        $out['background'] = $back === '' ? Frame::BUTTON['background'] : $back;
        $out['label'] = Data::str($post, 'label');
        foreach (array_keys(Frame::LIMITS) as $k) {
            $v = Data::str($post, $k);
            // O que não é número segue como veio, para a conferência recusar.
            $out[$k] = preg_match('/^\d{1,4}$/D', $v) === 1 ? (int) $v : $v;
        }

        return $out;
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
            $out['page_style'][] = $this->field("page_style[$k]", 'select', "page_$k", Data::str($style, $k), $this->options($values, $k));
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

        return $now === '' || isset($out[$now]) ? $out : $out + [$now => $this->t->t('adjust.v_lost_image')];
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
}
