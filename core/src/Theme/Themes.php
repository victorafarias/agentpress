<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\TextEdits;

/**
 * Identidade do site: cor, tipo e forma em um JSON curto. Os blocos usam só estes valores.
 * Combinação de cores ilegível é recusada, com a cor mais próxima que passa.
 */
final readonly class Themes
{
    public const HANDLE = 'site';
    /** link é a cor dos links e dos textos de destaque. Sem ela no tema, vale a de primary. */
    public const COLORS = ['background', 'surface', 'text', 'text_soft', 'line', 'primary', 'on_primary', 'link', 'accent', 'on_accent'];
    /** O nome de cada cor em CSS, sem os dois traços. */
    public const VARS = ['background' => 'fundo', 'surface' => 'superficie', 'text' => 'texto', 'text_soft' => 'texto-suave', 'line' => 'linha', 'primary' => 'destaque', 'on_primary' => 'sobre-destaque', 'link' => 'link', 'accent' => 'realce', 'on_accent' => 'sobre-realce'];
    /** Nome, em "switch", das cores do site, que não são uma variante. */
    public const MAIN = 'default';
    /** Pares conferidos: texto, fundos, contraste mínimo. O fundo do botão (primary) só responde pelo texto que vai sobre ele. */
    private const PAIRS = [
        ['text', ['background', 'surface'], 4.5],
        ['text_soft', ['background', 'surface'], 4.5],
        ['link', ['background', 'surface'], 4.5],
        ['on_primary', ['primary'], 4.5],
        ['on_accent', ['accent'], 4.5],
    ];
    /** nome => [família CSS, arquivos: [nome do arquivo, pesos, estilo]] */
    public const FONTS = [
        'inter' => ['"Inter", system-ui, sans-serif', [['inter-latin', '100 900', 'normal']]],
        'archivo' => ['"Archivo", system-ui, sans-serif', [['archivo-latin', '100 900', 'normal']]],
        'fraunces' => ['"Fraunces", Georgia, serif', [['fraunces-latin', '100 900', 'normal']]],
        'source-serif' => ['"Source Serif 4", Georgia, serif', [['source-serif-latin', '200 900', 'normal']]],
        'bitter' => ['"Bitter", Georgia, serif', [['bitter-latin', '100 900', 'normal']]],
        'figtree' => ['"Figtree", system-ui, sans-serif', [['figtree-latin', '300 900', 'normal']]],
        'karla' => ['"Karla", system-ui, sans-serif', [['karla-latin', '200 800', 'normal']]],
        'bricolage' => ['"Bricolage Grotesque", system-ui, sans-serif', [['bricolage-latin', '200 800', 'normal']]],
        'system-sans' => ['system-ui, -apple-system, "Segoe UI", sans-serif', []],
        'system-serif' => ['Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif', []],
        'mono' => ['ui-monospace, "Cascadia Mono", Consolas, monospace', []],
    ];
    public const SHAPES = [
        'radius' => ['none' => ['0px', '0px'], 'small' => ['3px', '4px'], 'medium' => ['8px', '14px'], 'large' => ['14px', '28px'], 'pill' => ['999px', '28px']],
        'spacing' => ['compact' => '0.8', 'normal' => '1', 'airy' => '1.3'],
        'width' => ['narrow' => '60rem', 'normal' => '72rem', 'wide' => '84rem'],
        'image' => ['square' => '0px', 'rounded' => 'var(--raio-g)', 'arch' => '999px 999px 0 0'],
        'line' => ['none' => '0px', 'thin' => '1px', 'strong' => '2px'],
        'top_space' => ['none' => '0px', 'small' => 'clamp(1rem, 2.5vw, 2rem)', 'normal' => 'clamp(2rem, 5vw, 4rem)', 'large' => 'clamp(3rem, 8vw, 6rem)', 'xlarge' => 'clamp(4rem, 11vw, 9rem)'],
    ];
    public const DEFAULT = [
        'name' => 'Base',
        'color' => ['background' => '#fbfaf7', 'surface' => '#f0eee7', 'text' => '#22251f', 'text_soft' => '#585c51', 'line' => '#d6d3c7', 'primary' => '#2f5d45', 'on_primary' => '#ffffff', 'accent' => '#c9d8b6', 'on_accent' => '#22301f'],
        'type' => ['heading' => 'source-serif', 'body' => 'figtree', 'size' => 17, 'ratio' => 1.25, 'heading_weight' => 600, 'heading_case' => 'normal'],
        'shape' => ['radius' => 'small', 'spacing' => 'normal', 'width' => 'normal', 'image' => 'rounded', 'line' => 'thin', 'header' => 'side'] + self::QUIET,
        'cookie_button' => Frame::BUTTON,
    ];
    /** Opções de shape que só vão para o tema quando saem do comum: um tema de antes delas continua igual no histórico. */
    private const QUIET = ['top_space' => 'normal', 'header_position' => 'static'];

    /** As duas folhas do site inteiro: a de base vem antes do CSS dos componentes, e a de ajustes, depois. */
    public const SHEETS = ['base_css', 'custom_css'];

    private const MAX_VARIANTS = 10;

    public function __construct(private ObjectStore $store, private Changesets $changesets, private Db $db, private Fonts $fonts)
    {
    }

    /** Com o pacote, o tema como está nele. */
    public function revision(?Changeset $c = null): ?Revision
    {
        return $this->store->with($c?->id, function (): ?Revision {
            $o = $this->store->byHandle('theme', self::HANDLE);

            return $o === null ? null : $this->store->visible($o);
        });
    }

    /** @return array<string, mixed> o tema do pacote, completo */
    public function in(Changeset $c): array
    {
        return $this->store->with($c->id, fn (): array => $this->current());
    }

    /** @return array<string, mixed> tema visível agora, completo */
    public function current(): array
    {
        return self::of($this->store);
    }

    /** @return array<string, mixed> o mesmo, para quem não pode depender deste serviço */
    public static function of(ObjectStore $store): array
    {
        return Data::toMap(array_replace_recursive(self::DEFAULT, $store->get('theme', self::HANDLE) ?? []));
    }

    /** @return array<string, list<string>> as opções de cada parte de shape */
    public static function shapes(): array
    {
        return array_map(array_keys(...), self::SHAPES) + ['header' => Frame::HEADERS, 'header_position' => Frame::POSITIONS];
    }

    /** O espaço acima do conteúdo, que acompanha o ritmo da página. */
    public static function topSpace(string $size): string
    {
        return 'calc(' . (self::SHAPES['top_space'][$size] ?? self::SHAPES['top_space']['normal']) . ' * var(--ritmo))';
    }

    /**
     * As cores em vigor em uma página: as do site ou as da variante que ela escolheu.
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    public static function pageColors(array $t, string $variant): array
    {
        return $variant === '' ? self::complete(Data::map($t, 'color')) : self::variantColors($t, $variant);
    }

    /**
     * Sem cor de link própria, ela é a dos botões, como sempre foi.
     *
     * @param array<string, mixed> $color
     *
     * @return array<string, mixed>
     */
    private static function complete(array $color): array
    {
        return $color + ['link' => $color['primary'] ?? '#000000'];
    }

    /**
     * Os dois esquemas de cor entre os quais a pessoa pode escolher nesta página, do claro para o escuro. Vazio quando ela não escolhe:
     * o tema não tem a troca, ou a página usa um terceiro esquema de propósito.
     *
     * @param array<string, mixed> $t
     * @param string $variant o esquema da página
     *
     * @return array{light: string, dark: string}|array{} com "" para as cores do site
     */
    public static function schemes(array $t, string $variant): array
    {
        $names = Data::strings($t, 'switch.between');
        $known = Data::map($t, 'variants');
        $names = array_map(static fn (string $n): string => $n === self::MAIN && !isset($known[$n]) ? '' : $n, $names);
        if (count($names) !== 2 || $names[0] === $names[1] || !in_array($variant, $names, true) || array_filter($names, static fn (string $n): bool => $n !== '' && !isset($known[$n])) !== []) {
            return [];
        }
        usort($names, static fn (string $a, string $b): int => self::shade($t, $b) <=> self::shade($t, $a));

        return ['light' => $names[0], 'dark' => $names[1]];
    }

    /** @param array<string, mixed> $t */
    public static function isDark(array $t, string $variant): bool
    {
        return self::shade($t, $variant) < 0;
    }

    /**
     * Acima de zero, o fundo é claro. Quanto maior, mais claro.
     *
     * @param array<string, mixed> $t
     */
    private static function shade(array $t, string $variant): float
    {
        $b = Data::str(self::pageColors($t, $variant), 'background');

        return Color::contrast($b, '#000000') - Color::contrast($b, '#ffffff');
    }

    /** Como a página é marcada quando usa este esquema. As cores do site são a página sem marca. */
    public static function marked(string $variant): string
    {
        return $variant === '' ? ':root:not([data-theme])' : ':root[data-theme="' . $variant . '"]';
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array{Revision, array<string, mixed>}
     */
    public function update(Changeset $c, array $changes): array
    {
        return $this->store->with($c->id, function () use ($c, $changes): array {
            $before = $this->current();
            $o = $this->store->byHandle('theme', self::HANDLE);
            $base = Data::strOrNull($changes, 'base_revision');
            $edits = Data::maps($changes, 'css_edits');
            if ($edits !== []) {
                $twice = array_filter(self::SHEETS, static fn (string $k): bool => array_key_exists($k, $changes) && in_array($k, array_column($edits, 'sheet'), true));
                if ($twice !== []) {
                    throw new ToolError('invalid_theme', [], ['problems' => [['field' => implode(', ', $twice), 'problem' => 'send the whole text or css_edits for this sheet, not both']]]);
                }
                // Sem tema gravado não há versão para citar, nem trecho para encontrar.
                $base ??= $o === null || $this->store->visible($o) === null ? null : throw new ToolError('base_revision_needed', ['read' => 'theme_get']);
            }
            $read = $base === null || $o === null ? null : $this->changesets->read($c, $o, $base);
            $sheets = array_combine(self::SHEETS, array_map(static fn (string $k): string => Data::str($before, $k), self::SHEETS));
            $t = $this->merge($before, TextEdits::apply($sheets, $edits, 'theme_get') + $changes);
            $this->check($t);
            $this->keepUsed(array_keys(array_diff_key(Data::map($before, 'variants'), Data::map($t, 'variants'))), $c);
            $r = $this->changesets->stage($c, $this->store->ensure('theme', self::HANDLE), $t, 'upsert', $read);

            return [$r, $t];
        });
    }

    /**
     * @param array<string, mixed> $t
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function merge(array $t, array $in): array
    {
        $problems = [];
        if (Data::str($in, 'name') !== '') {
            $t['name'] = mb_substr(Data::str($in, 'name'), 0, 60);
        }
        $color = self::colors(Data::map($t, 'color'), Data::map($in, 'color'), 'color', $problems);
        $variants = Data::map($t, 'variants');
        foreach (Data::map($in, 'variants') as $name => $v) {
            if ($v === null) {
                unset($variants[$name]);
                continue;
            }
            $given = Data::toMap($v);
            if ($name === self::MAIN && !isset($variants[$name])) {
                $problems[] = ['field' => "variants.$name", 'problem' => 'this name means the main colors of the site in "switch". Choose another, for example dark'];
            } elseif (preg_match('/^[a-z][a-z0-9-]{0,29}$/D', $name) !== 1) {
                $problems[] = ['field' => "variants.$name", 'problem' => 'name: use lowercase letters, numbers and -, starting with a letter, for example dark'];
            } elseif (array_diff(array_keys($given), ['color']) !== [] || Data::map($given, 'color') === []) {
                $problems[] = ['field' => "variants.$name", 'problem' => 'send {"color": {...}} with the colors that differ from the main ones, or null to remove the variant. Type and shape are the same in the whole site'];
            } else {
                $variants[$name] = ['color' => self::colors(Data::map(Data::toMap($variants[$name] ?? []), 'color'), Data::map($given, 'color'), "variants.$name.color", $problems)];
            }
        }
        if (count($variants) > self::MAX_VARIANTS) {
            $problems[] = ['field' => 'variants', 'problem' => 'up to ' . self::MAX_VARIANTS];
        }
        $before = Data::map($t, 'fonts');
        $fonts = $this->fonts->read($before, Data::map($in, 'fonts'), $problems);
        $type = Data::map($t, 'type');
        foreach (Data::map($in, 'type') as $k => $v) {
            $ok = match ($k) {
                'heading', 'body' => isset(self::FONTS[Data::toStr($v)]) || isset($fonts[Data::toStr($v)]),
                'size' => is_numeric($v) && $v >= 14 && $v <= 22,
                'ratio' => is_numeric($v) && $v >= 1.1 && $v <= 1.6,
                'heading_weight' => is_int($v) && $v >= 200 && $v <= 900,
                'heading_case' => in_array($v, ['normal', 'upper'], true),
                default => false,
            };
            if ($ok) {
                $type[$k] = $v;
            } else {
                $problems[] = ['field' => "type.$k", 'problem' => 'heading and body: ' . implode(', ', [...array_keys(self::FONTS), ...array_keys($fonts)]) . '; size: 14 to 22; ratio: 1.1 to 1.6; heading_weight: 200 to 900; heading_case: normal or upper'
                    . (in_array($k, ['size', 'ratio', 'heading_weight', 'heading_case'], true) ? '' : '. ' . Fonts::HOW)];
            }
        }
        foreach (['heading', 'body'] as $k) {
            if (isset($before[Data::str($type, $k)]) && !isset($fonts[Data::str($type, $k)])) {
                $problems[] = ['field' => 'fonts.' . Data::str($type, $k), 'problem' => "type.$k uses this font. Choose another for it in the same call"];
            }
        }
        $shape = Data::map($t, 'shape');
        $accepted = self::shapes();
        foreach (Data::map($in, 'shape') as $k => $v) {
            $options = $accepted[$k] ?? [];
            if (in_array($v, $options, true)) {
                $shape[$k] = $v;
            } else {
                $problems[] = ['field' => "shape.$k", 'problem' => $options === [] ? 'unknown. Use: ' . implode(', ', array_keys($accepted)) : 'use one of: ' . implode(', ', $options)];
            }
        }
        $shape = array_filter($shape, static fn (mixed $v, string $k): bool => $v !== (self::QUIET[$k] ?? null), ARRAY_FILTER_USE_BOTH);
        $button = Data::map($t, 'cookie_button');
        $button = Frame::kept(array_key_exists('cookie_button', $in) ? Frame::button($button, $in['cookie_button'], $problems) : $button);
        $templates = Data::map($t, 'templates');
        $templates = array_key_exists('templates', $in) ? Frame::templates($templates, $in['templates'], $problems) : $templates;
        $css = [];
        foreach (self::SHEETS as $k) {
            $css[$k] = array_key_exists($k, $in) ? self::shared($k, $in[$k], $problems) : Data::str($t, $k);
        }
        $switch = self::toggle(array_key_exists('switch', $in) ? Data::map($in, 'switch') : Data::map($t, 'switch'), $variants, $problems);
        if ($problems !== []) {
            throw new ToolError('invalid_theme', [], ['problems' => $problems]);
        }

        return ['name' => $t['name'] ?? 'Site', 'color' => $color, 'type' => $type, 'shape' => $shape] + ($fonts === [] ? [] : ['fonts' => $fonts]) + ($variants === [] ? [] : ['variants' => $variants]) + ($switch === [] ? [] : ['switch' => $switch])
            + ($templates === [] ? [] : ['templates' => $templates]) + ($button === [] ? [] : ['cookie_button' => $button]) + array_filter($css, static fn (string $v): bool => $v !== '');
    }

    /**
     * Uma das folhas do site inteiro, conferida e guardada como foi escrita.
     *
     * @param list<array<string, mixed>> $problems
     */
    private static function shared(string $field, mixed $given, array &$problems): string
    {
        if ($given !== null && !is_string($given)) {
            $problems[] = ['field' => $field, 'problem' => 'send the whole CSS as one text, or null to remove it'];

            return '';
        }
        $css = rtrim(str_replace(["\r\n", "\r"], "\n", $given ?? ''));
        try {
            CssScope::site($css, $field === self::SHEETS[0]);
        } catch (TemplateError $e) {
            $problems[] = ['field' => $field, 'problem' => $e->getMessage()] + ($e->atLine > 0 ? ['line' => $e->atLine] : []);
        }

        return trim($css) === '' ? '' : $css;
    }

    /**
     * A troca de esquema de cor por quem visita.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed> $variants
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    private static function toggle(array $in, array $variants, array &$problems): array
    {
        if ($in === []) {
            return [];
        }
        $between = array_values(Data::strings($in, 'between'));
        $start = Data::str($in, 'start', 'page');
        $missing = array_filter($between, static fn (string $n): bool => $n !== self::MAIN && !isset($variants[$n]));
        if (count($between) !== 2 || $between[0] === $between[1] || $missing !== []) {
            $problems[] = ['field' => 'switch.between', 'problem' => 'give two different color schemes: "' . self::MAIN . '" for the main colors of the site and the names in variants (' . (implode(', ', array_keys($variants)) ?: 'none yet') . '). Example: ["' . self::MAIN . '", "dark"]. To remove a variant used here, send "switch": null in the same call'];
        }
        if (!in_array($start, ['page', 'system'], true) || array_diff(array_keys($in), ['between', 'start']) !== []) {
            $problems[] = ['field' => 'switch.start', 'problem' => 'page: the visitor starts with the colors of the page. system: with the light or dark preference of their device. Only between and start are accepted'];
        }

        return ['between' => $between, 'start' => $start];
    }

    /**
     * @param array<string, mixed> $color
     * @param array<string, mixed> $in
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    private static function colors(array $color, array $in, string $at, array &$problems): array
    {
        foreach ($in as $k => $v) {
            $hex = Color::normalize(Data::toStr($v));
            if ($k === 'link' && ($v === null || $v === '')) {
                unset($color['link']);
            } elseif (!in_array($k, self::COLORS, true)) {
                $problems[] = ['field' => "$at.$k", 'problem' => 'unknown. Use: ' . implode(', ', self::COLORS)];
            } elseif ($hex === null) {
                $problems[] = ['field' => "$at.$k", 'problem' => 'write the color as #rrggbb'];
            } else {
                $color[$k] = $hex;
            }
        }

        return $color;
    }

    /**
     * As cores de uma variante: as do site com as trocas dela.
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    private static function variantColors(array $t, string $name): array
    {
        $own = Data::map(Data::toMap(Data::map($t, 'variants')[$name] ?? []), 'color');
        // Quem troca só a cor dos botões continua com os links na mesma cor deles, e não na do outro esquema.
        $own += isset($own['primary']) ? ['link' => $own['primary']] : [];

        return self::complete(array_replace(Data::map($t, 'color'), $own));
    }

    /**
     * Uma variante em uso não some: a página dela mudaria de cor sem ninguém pedir.
     *
     * @param list<string> $gone
     */
    private function keepUsed(array $gone, Changeset $c): void
    {
        foreach ($gone as $name) {
            $staged = [];
            $pages = [];
            foreach ($this->store->stagedIn($c->id) as $r) {
                $staged[] = $r->objectId;
                if ($r->operation === 'upsert' && Data::str($r->payload, 'theme_variant') === $name) {
                    $pages[] = Data::str($r->payload, 'path');
                }
            }
            // MySQL grava o JSON com espaço depois dos dois-pontos; MariaDB guarda como chegou.
            foreach ($this->db->rows("SELECT e.object_id, e.path FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.status = 'published' AND (r.payload LIKE ? OR r.payload LIKE ?) ORDER BY e.path LIMIT 50", ['%"theme_variant": "' . $name . '"%', '%"theme_variant":"' . $name . '"%']) as $r) {
                if (!in_array(Data::int($r, 'object_id'), $staged, true)) {
                    $pages[] = Data::str($r, 'path');
                }
            }
            if ($pages !== []) {
                throw new ToolError('variant_in_use', ['variant' => $name], ['pages' => array_slice($pages, 0, 20)]);
            }
        }
    }

    /** @param array<string, mixed> $t */
    private function check(array $t): void
    {
        $bad = self::unreadable(self::pageColors($t, ''));
        foreach (array_keys(Data::map($t, 'variants')) as $name) {
            foreach (self::unreadable(self::variantColors($t, $name)) as $pair) {
                $bad[] = ['variant' => $name] + $pair;
            }
        }
        if ($bad !== []) {
            $in = $bad[0]['variant'] ?? '';
            throw new ToolError('low_contrast', ['color' => ($in === '' ? '' : "variants.$in.") . $bad[0]['color'], 'contrast' => (string) $bad[0]['contrast'], 'suggestion' => $bad[0]['nearest_that_passes']], ['pairs' => $bad]);
        }
    }

    /**
     * @param array<string, mixed> $color
     *
     * @return list<array{color: string, value: string, against: list<string>, contrast: float, required: float, nearest_that_passes: string}>
     */
    private static function unreadable(array $color): array
    {
        $bad = [];
        foreach (self::PAIRS as [$fg, $backs, $min]) {
            $fore = Data::str($color, $fg);
            $against = array_map(static fn (string $b): string => Data::str($color, $b), $backs);
            $worst = min(array_map(static fn (string $b): float => Color::contrast($fore, $b), $against));
            if ($worst < $min) {
                $bad[] = ['color' => $fg, 'value' => $fore, 'against' => $backs, 'contrast' => round($worst, 2), 'required' => $min, 'nearest_that_passes' => Color::nearest($fore, $against, $min)];
            }
        }

        return $bad;
    }

    /**
     * Medição mostrada ao agente e no painel.
     *
     * @param array<string, mixed> $t
     *
     * @return list<array{color: string, against: string, contrast: float}>
     */
    public static function measure(array $t): array
    {
        $out = [];
        $c = self::pageColors($t, '');
        foreach (self::PAIRS as [$fg, $backs]) {
            foreach ($backs as $b) {
                $out[] = ['color' => $fg, 'against' => $b, 'contrast' => round(Color::contrast(Data::str($c, $fg), Data::str($c, $b)), 2)];
            }
        }

        return $out;
    }

    /**
     * A mesma medição, para cada variante.
     *
     * @param array<string, mixed> $t
     *
     * @return array<string, list<array{color: string, against: string, contrast: float}>>
     */
    public static function measureVariants(array $t): array
    {
        $out = [];
        foreach (array_keys(Data::map($t, 'variants')) as $name) {
            $out[$name] = self::measure(['color' => self::variantColors($t, $name)]);
        }

        return $out;
    }

    /**
     * Só as cores da variante, valendo na página marcada com data-theme.
     *
     * @param array<string, mixed> $t
     */
    public static function variantCss(array $t, string $name): string
    {
        if ($name === '') {
            return '';
        }
        $c = self::variantColors($t, $name);

        // Campos, barras de rolagem e calendário do navegador acompanham o fundo.
        return self::marked($name) . '{color-scheme:' . (self::isDark($t, $name) ? 'dark' : 'light') . ';' . implode(';', self::colorVars($c)) . '}';
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return list<string>
     */
    private static function colorVars(array $c): array
    {
        $v = [];
        foreach (self::VARS as $k => $n) {
            $v[] = "--$n:" . (Color::normalize(Data::str($c, $k)) ?? '#000000');
        }

        return $v;
    }

    /**
     * Variáveis CSS e fontes do tema.
     *
     * @param array<string, mixed> $t
     * @param array<string, array{string, string}> $fonts as que o tema declara e esta página usa: nome => [família CSS, @font-face]
     */
    public static function css(array $t, string $assets, array $fonts = []): string
    {
        $y = Data::map($t, 'type');
        $s = Data::map($t, 'shape');
        $v = self::colorVars(self::pageColors($t, ''));
        $faces = array_column($fonts, 1);
        foreach (['heading' => 'fonte-titulo', 'body' => 'fonte-texto'] as $k => $n) {
            $own = $fonts[Data::str($y, $k)] ?? null;
            if ($own !== null) {
                $v[] = "--$n:" . $own[0];
                continue;
            }
            [$family, $own] = self::font(Data::str($y, $k), $assets) ?? [self::FONTS['system-sans'][0], ''];
            $v[] = "--$n:$family";
            $faces[] = $own;
        }
        [$rs, $rl] = self::SHAPES['radius'][Data::str($s, 'radius')] ?? self::SHAPES['radius']['small'];
        $ratio = max(1.1, min(1.6, Data::float($y, 'ratio', 1.25)));
        array_push(
            $v,
            '--corpo:' . round(max(14, min(22, Data::float($y, 'size', 17))) / 16, 4) . 'rem',
            '--passo:' . $ratio,
            '--peso-titulo:' . max(200, min(900, Data::int($y, 'heading_weight', 600))),
            '--caixa-titulo:' . (Data::str($y, 'heading_case') === 'upper' ? 'uppercase' : 'none'),
            "--raio-p:$rs",
            "--raio-g:$rl",
            '--ritmo:' . (self::SHAPES['spacing'][Data::str($s, 'spacing')] ?? '1'),
            '--largura:' . (self::SHAPES['width'][Data::str($s, 'width')] ?? '72rem'),
            '--raio-imagem:' . (self::SHAPES['image'][Data::str($s, 'image')] ?? '0px'),
            '--fio:' . (self::SHAPES['line'][Data::str($s, 'line')] ?? '1px'),
            '--miolo-topo:' . self::topSpace(Data::str($s, 'top_space')),
            ...Frame::vars($t),
        );

        return implode('', array_unique($faces)) . ':root{' . implode(';', $v) . '}';
    }

    /** @return array{string, string}|null [família CSS, @font-face] de uma fonte que vem com o sistema */
    public static function font(string $name, string $assets): ?array
    {
        if (!isset(self::FONTS[$name])) {
            return null;
        }
        [$family, $files] = self::FONTS[$name];

        return [$family, implode('', array_map(static fn (array $f): string => '@font-face{font-family:' . explode(',', $family)[0] . ";src:url(\"$assets/fontes/$f[0].woff2\") format(\"woff2\");font-weight:$f[1];font-style:$f[2];font-display:swap}", $files))];
    }

    /** @return array<string, array<string, mixed>> pontos de partida oferecidos no instalador */
    public static function starters(string $root): array
    {
        $out = [];
        foreach (glob($root . '/themes/base/starters/*.json') ?: [] as $f) {
            $out[basename($f, '.json')] = Json::map(file_get_contents($f));
        }

        return $out;
    }
}
