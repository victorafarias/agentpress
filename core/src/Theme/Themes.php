<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Identidade do site: cor, tipo e forma em um JSON curto. Os blocos usam só estes valores.
 * Combinação de cores ilegível é recusada, com a cor mais próxima que passa.
 */
final readonly class Themes
{
    public const HANDLE = 'site';
    public const COLORS = ['background', 'surface', 'text', 'text_soft', 'line', 'primary', 'on_primary', 'accent', 'on_accent'];
    /** Pares conferidos: texto, fundos, contraste mínimo. */
    private const PAIRS = [
        ['text', ['background', 'surface'], 4.5],
        ['text_soft', ['background', 'surface'], 4.5],
        ['primary', ['background', 'surface'], 4.5],
        ['on_primary', ['primary'], 4.5],
        ['on_accent', ['accent'], 4.5],
    ];
    /** nome => [família CSS, arquivos: [nome do arquivo, pesos, estilo]] */
    public const FONTS = [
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
    ];
    public const DEFAULT = [
        'name' => 'Base',
        'color' => ['background' => '#fbfaf7', 'surface' => '#f0eee7', 'text' => '#22251f', 'text_soft' => '#585c51', 'line' => '#d6d3c7', 'primary' => '#2f5d45', 'on_primary' => '#ffffff', 'accent' => '#c9d8b6', 'on_accent' => '#22301f'],
        'type' => ['heading' => 'source-serif', 'body' => 'figtree', 'size' => 17, 'ratio' => 1.25, 'heading_weight' => 600, 'heading_case' => 'normal'],
        'shape' => ['radius' => 'small', 'spacing' => 'normal', 'width' => 'normal', 'image' => 'rounded', 'line' => 'thin', 'header' => 'side'],
    ];

    public function __construct(private ObjectStore $store, private Changesets $changesets)
    {
    }

    /** @return array<string, mixed> tema visível agora, completo */
    public function current(): array
    {
        return Data::toMap(array_replace_recursive(self::DEFAULT, $this->store->get('theme', self::HANDLE) ?? []));
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array{Revision, array<string, mixed>}
     */
    public function update(Changeset $c, array $changes): array
    {
        return $this->store->with($c->id, function () use ($c, $changes): array {
            $t = $this->merge($this->current(), $changes);
            $this->check($t);
            $r = $this->changesets->stage($c, $this->store->ensure('theme', self::HANDLE), $t);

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
        $color = Data::map($t, 'color');
        foreach (Data::map($in, 'color') as $k => $v) {
            $hex = Color::normalize(Data::toStr($v));
            if (!in_array($k, self::COLORS, true)) {
                $problems[] = ['field' => "color.$k", 'problem' => 'unknown. Use: ' . implode(', ', self::COLORS)];
            } elseif ($hex === null) {
                $problems[] = ['field' => "color.$k", 'problem' => 'write the color as #rrggbb'];
            } else {
                $color[$k] = $hex;
            }
        }
        $type = Data::map($t, 'type');
        foreach (Data::map($in, 'type') as $k => $v) {
            $ok = match ($k) {
                'heading', 'body' => isset(self::FONTS[Data::toStr($v)]),
                'size' => is_numeric($v) && $v >= 14 && $v <= 22,
                'ratio' => is_numeric($v) && $v >= 1.1 && $v <= 1.6,
                'heading_weight' => is_int($v) && $v >= 200 && $v <= 900,
                'heading_case' => in_array($v, ['normal', 'upper'], true),
                default => false,
            };
            if ($ok) {
                $type[$k] = $v;
            } else {
                $problems[] = ['field' => "type.$k", 'problem' => 'heading and body: ' . implode(', ', array_keys(self::FONTS)) . '; size: 14 to 22; ratio: 1.1 to 1.6; heading_weight: 200 to 900; heading_case: normal or upper'];
            }
        }
        $shape = Data::map($t, 'shape');
        foreach (Data::map($in, 'shape') as $k => $v) {
            $options = $k === 'header' ? ['side', 'center', 'overlay'] : array_keys(self::SHAPES[$k] ?? []);
            if (in_array($v, $options, true)) {
                $shape[$k] = $v;
            } else {
                $problems[] = ['field' => "shape.$k", 'problem' => $options === [] ? 'unknown. Use: header, ' . implode(', ', array_keys(self::SHAPES)) : 'use one of: ' . implode(', ', $options)];
            }
        }
        if ($problems !== []) {
            throw new ToolError('invalid_theme', [], ['problems' => $problems]);
        }

        return ['name' => $t['name'] ?? 'Site', 'color' => $color, 'type' => $type, 'shape' => $shape];
    }

    /** @param array<string, mixed> $t */
    private function check(array $t): void
    {
        $color = Data::map($t, 'color');
        $bad = [];
        foreach (self::PAIRS as [$fg, $backs, $min]) {
            $fore = Data::str($color, $fg);
            $against = array_map(static fn (string $b): string => Data::str($color, $b), $backs);
            $worst = min(array_map(static fn (string $b): float => Color::contrast($fore, $b), $against));
            if ($worst < $min) {
                $bad[] = ['color' => $fg, 'value' => $fore, 'against' => $backs, 'contrast' => round($worst, 2), 'required' => $min, 'nearest_that_passes' => Color::nearest($fore, $against, $min)];
            }
        }
        if ($bad !== []) {
            throw new ToolError('low_contrast', ['color' => $bad[0]['color'], 'contrast' => (string) $bad[0]['contrast'], 'suggestion' => $bad[0]['nearest_that_passes']], ['pairs' => $bad]);
        }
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
        $c = Data::map($t, 'color');
        foreach (self::PAIRS as [$fg, $backs]) {
            foreach ($backs as $b) {
                $out[] = ['color' => $fg, 'against' => $b, 'contrast' => round(Color::contrast(Data::str($c, $fg), Data::str($c, $b)), 2)];
            }
        }

        return $out;
    }

    /**
     * Variáveis CSS e fontes do tema.
     *
     * @param array<string, mixed> $t
     */
    public static function css(array $t, string $assets): string
    {
        $c = Data::map($t, 'color');
        $y = Data::map($t, 'type');
        $s = Data::map($t, 'shape');
        $names = ['background' => 'fundo', 'surface' => 'superficie', 'text' => 'texto', 'text_soft' => 'texto-suave', 'line' => 'linha', 'primary' => 'destaque', 'on_primary' => 'sobre-destaque', 'accent' => 'realce', 'on_accent' => 'sobre-realce'];
        $v = [];
        foreach ($names as $k => $n) {
            $v[] = "--$n:" . (Color::normalize(Data::str($c, $k)) ?? '#000000');
        }
        $faces = '';
        $done = [];
        foreach (['heading' => 'fonte-titulo', 'body' => 'fonte-texto'] as $k => $n) {
            $font = self::FONTS[Data::str($y, $k)] ?? self::FONTS['system-sans'];
            $v[] = "--$n:" . $font[0];
            foreach ($font[1] as [$file, $weights, $style]) {
                if (!isset($done[$file])) {
                    $done[$file] = true;
                    $faces .= '@font-face{font-family:' . explode(',', $font[0])[0] . ";src:url(\"$assets/fontes/$file.woff2\") format(\"woff2\");font-weight:$weights;font-style:$style;font-display:swap}";
                }
            }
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
        );

        return $faces . ':root{' . implode(';', $v) . '}';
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
