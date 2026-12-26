<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\ObjectStore;
use AgentPress\I18n\Translator;
use AgentPress\Support\Data;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Icons;
use AgentPress\Theme\Themes;

/**
 * Os campos das telas de ajuste, feitos das mesmas listas que as ferramentas do agente aceitam.
 * Cada campo é { nome, tipo, rotulo, valor, opcoes, dica, falta }, e a macro m.item o desenha. "falta" marca o obrigatório.
 *
 * @phpstan-type Field array{nome: string, tipo: string, rotulo: string, valor: mixed, opcoes: array<string, string>, dica: string, proprio: string, falta: bool}
 */
final readonly class AdjustFields
{
    /** Blocos que o painel ajusta por dentro. O texto dos outros continua com o agente. */
    public const COMPONENTS = ['core/layout', 'core/nav', 'core/icon', 'core/redirect', 'core/form'];
    /** Os que o painel também põe na página: não dependem de outro bloco para fazer sentido. */
    public const ADDABLE = ['core/redirect', 'core/form', 'core/nav', 'core/icon'];
    private const OWN = '_propria';
    private const SIDE = ['tablet', 'phone'];
    private const BLANK_ROWS = 3;

    public function __construct(private Translator $t, private ObjectStore $store)
    {
    }

    /**
     * @param array<string, string> $options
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
        ], 'page_style' => $this->background('page_style', $style), 'seo' => [
            $this->field('seo_title', 'text', 'seo_title', Data::str($p, 'seo.title')),
            $this->field('title_exact', 'check', 'title_exact', Data::bool($p, 'seo.title_exact')),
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
            'theme_variant' => Data::str($post, 'theme_variant'), 'hide_header' => Data::str($post, 'hide_header') === '1', 'hide_footer' => Data::str($post, 'hide_footer') === '1',
            'page_style' => self::readBackground($style) + self::chosen($style, array_keys(BlockStyle::PAGE)),
            'seo' => ['title' => Data::str($post, 'seo_title'), 'title_exact' => Data::str($post, 'title_exact') === '1'],
        ];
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
    public function style(array $style, bool $top, bool $inColumns): array
    {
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
            'space' => $all(['width', 'max_width', 'content_width', 'align', 'text_align', 'padding', 'margin_top', 'margin_bottom'], $style, 'style'),
            'edge' => [...$all(['border', 'border_sides'], $style, 'style'), $this->color('style[border_color]', 'border_color', $style['border_color'] ?? '', 'adjust.v_line_color'), ...$all(['radius', 'shadow'], $style, 'style')],
            'place' => [...$all([...$place, ...($top ? ['corner'] : [])], $style, 'style'), $this->field('style[hide_on]', 'checks', 'hide_on', Data::strings($style, 'hide_on'), $this->options(BlockStyle::SCREENS, 'screen', false))],
        ];
        foreach (self::SIDE as $screen) {
            $out[$screen] = $all(['padding', 'text_align', 'align', 'max_width', 'margin_top', 'margin_bottom', ...$place], Data::map($style, $screen), "style[$screen]");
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
            unset($out['corner']);
        }
        $out['hide_on'] = Data::strings($post, 'hide_on');
        foreach (self::SIDE as $screen) {
            $shown = ['padding' => 1, 'text_align' => 1, 'align' => 1, 'max_width' => 1, 'margin_top' => 1, 'margin_bottom' => 1, 'position' => 1];
            $out[$screen] = self::chosen(Data::map($post, $screen), array_keys(BlockStyle::OPTIONS)) + array_diff_key(Data::map($before, $screen), $shown);
        }

        return array_filter($out, static fn (mixed $v): bool => $v !== []);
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
        foreach (Data::map($schema, 'properties') as $k => $s) {
            $s = Data::toMap($s);
            $family = basename($component) . '_' . $k;
            $label = $this->t->has("adjust.f_$family") ? $family : $k;
            $v = $props[$k] ?? null;
            $name = "props[$k]";
            $type = Data::str($s, 'type');
            if (Data::str($s, 'kind') === 'richtext') {
                continue;
            }
            $field = match (true) {
                $type === 'boolean' => $this->field($name, 'check', $label, $v ?? ($s['default'] ?? false)),
                $type === 'integer' => $this->field($name, 'number', $label, $v ?? ($s['default'] ?? ''), ['min' => Data::toStr($s['minimum'] ?? ''), 'max' => Data::toStr($s['maximum'] ?? '')]),
                isset($s['enum']) => $this->field($name, 'select', $label, $v ?? ($s['default'] ?? ''), $this->options(Data::strings($s, 'enum'), $family, false)),
                $type === 'array' && Data::str($s, 'items.type') === 'object' => $this->rows($name, $label, Data::maps($props, $k), Data::map($s, 'items.properties')),
                $type === 'array' => $this->field($name, 'text', $label, implode(', ', Data::strings($props, $k))),
                $k === 'icon', $k === 'menu', $k === 'form' => $this->field($name, 'select', $label, Data::toStr($v), $this->names($k, Data::toStr($v))),
                default => $this->field($name, Data::int($s, 'maxLength') > 200 && Data::str($s, 'kind') === '' ? 'textarea' : 'text', $label, Data::toStr($v)),
            };
            $out[] = ['falta' => in_array($k, Data::strings($schema, 'required'), true)] + $field;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $schema
     *
     * @return Field
     */
    private function rows(string $name, string $label, array $rows, array $schema): array
    {
        $list = [];
        for ($i = 0; $i < count($rows) + self::BLANK_ROWS; ++$i) {
            $list[] = array_map(
                fn (string $k): array => $this->field("{$name}[$i][$k]", $k === 'icon' ? 'select' : 'text', $k, Data::str($rows[$i] ?? [], $k), $k === 'icon' ? $this->names('icon', Data::str($rows[$i] ?? [], $k)) : []),
                array_map(strval(...), array_keys($schema)),
            );
        }

        return $this->field($name, 'rows', $label, $list);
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
    public function readProps(array $post, array $schema, array $before): array
    {
        $out = $before;
        foreach (Data::map($schema, 'properties') as $k => $s) {
            $s = Data::toMap($s);
            $type = Data::str($s, 'type');
            if (Data::str($s, 'kind') === 'richtext') {
                continue;
            }
            $v = match (true) {
                $type === 'boolean' => Data::str($post, $k) === '1',
                $type === 'integer' => preg_match('/^\d{1,6}$/D', trim(Data::str($post, $k))) === 1 ? (int) trim(Data::str($post, $k)) : null,
                $type === 'array' && Data::str($s, 'items.type') === 'object' => self::filled(Data::maps($post, $k)),
                $type === 'array' => preg_split('/[\s,;]+/', Data::str($post, $k), -1, PREG_SPLIT_NO_EMPTY) ?: [],
                default => trim(Data::str($post, $k)),
            };
            if ($v === null || $v === '' || $v === [] || (!array_key_exists($k, $before) && $v === ($s['default'] ?? ($type === 'boolean' ? false : null)))) {
                unset($out[$k]);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, string>> sem as linhas deixadas em branco
     */
    private static function filled(array $rows): array
    {
        $out = array_map(static fn (array $r): array => array_filter(array_map(static fn (mixed $v): string => trim(Data::toStr($v)), $r), static fn (string $v): bool => $v !== ''), $rows);

        return array_values(array_filter($out, static fn (array $r): bool => array_diff_key($r, ['icon' => 1]) !== []));
    }
}
