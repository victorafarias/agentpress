<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;

/**
 * A moldura que o tema controla em toda página, também nas de plugins: como o cabeçalho se comporta ao rolar
 * e o botão que reabre o aviso de cookies. São opções fechadas, para o que fica preso à tela nunca cobrir o texto nem o aviso.
 */
final class Frame
{
    public const HEADERS = ['side', 'center', 'overlay'];
    /** static rola com a página. sticky e fixed ficam na tela: o primeiro ocupa lugar na página, o segundo flutua sobre ela. */
    public const POSITIONS = ['static', 'sticky', 'fixed'];
    /** footer é o botão que o layout escreve no rodapé. Nos outros dois, quem o põe na página é o sistema. */
    public const BUTTON = ['position' => 'footer', 'show' => 'icon', 'size' => 'medium', 'background' => 'primary', 'shadow' => 'small', 'offset_bottom' => 16, 'offset_side' => 16];
    public const CHOICES = ['position' => ['footer', 'bottom_left', 'bottom_right'], 'show' => ['icon', 'text'], 'size' => ['small', 'medium', 'large'], 'shadow' => ['none', 'small', 'medium', 'large']];
    public const LIMITS = ['offset_bottom' => 200, 'offset_side' => 100];
    /** O menor já é um alvo que o dedo acerta. */
    private const SIZES = ['small' => '2.75rem', 'medium' => '3.25rem', 'large' => '4rem'];
    /** fundo => o texto que o tema já garante legível sobre ele, em qualquer esquema de cor. "line" fica de fora: nenhum par a confere. */
    private const PAIRS = ['background' => 'text', 'surface' => 'text', 'text' => 'background', 'text_soft' => 'background', 'primary' => 'on_primary', 'on_primary' => 'primary', 'link' => 'background', 'accent' => 'on_accent', 'on_accent' => 'accent'];

    /** @return list<string> as cores do tema que servem de fundo para o botão */
    public static function backgrounds(): array
    {
        return array_keys(self::PAIRS);
    }

    /**
     * Junta o pedido ao que o tema já tem. Muda só o que veio; null volta tudo ao começo.
     *
     * @param array<string, mixed> $now
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    public static function button(array $now, mixed $in, array &$problems): array
    {
        $now = array_replace(self::BUTTON, array_intersect_key($now, self::BUTTON));
        if ($in === null || $in === []) {
            return self::BUTTON;
        }
        if (!is_array($in)) {
            $problems[] = ['field' => 'cookie_button', 'problem' => 'use an object with any of: ' . implode(', ', array_keys(self::BUTTON)) . '. null goes back to the link in the footer'];
        }
        foreach (Data::toMap($in) as $k => $v) {
            $why = match (true) {
                isset(self::CHOICES[$k]) => in_array($v, self::CHOICES[$k], true) ? '' : 'use one of: ' . implode(', ', self::CHOICES[$k]),
                isset(self::LIMITS[$k]) => is_int($v) && $v >= 0 && $v <= self::LIMITS[$k] ? '' : 'use a whole number of pixels, from 0 to ' . self::LIMITS[$k],
                $k === 'background' => is_string($v) && (isset(self::PAIRS[$v]) || (str_starts_with($v, '#') && Color::normalize($v) !== null)) ? '' : 'use a color of the theme (' . implode(', ', self::backgrounds()) . ') or #rrggbb. The color of the icon or text over it is chosen by the site',
                default => 'unknown. Use: ' . implode(', ', array_keys(self::BUTTON)),
            };
            if ($why !== '') {
                $problems[] = ['field' => 'cookie_button.' . $k, 'problem' => $why];
                continue;
            }
            $now[$k] = $k === 'background' && is_string($v) ? Color::normalize($v) ?? $v : $v;
        }

        return $now;
    }

    /**
     * As variáveis do botão, para o CSS do site poder partir delas. Vazio quando ele fica no rodapé.
     *
     * @param array<string, mixed> $theme
     *
     * @return list<string>
     */
    public static function vars(array $theme): array
    {
        $b = array_replace(self::BUTTON, Data::map($theme, 'cookie_button'));
        if ($b['position'] === 'footer') {
            return [];
        }
        $back = Data::str($b, 'background');
        $pair = self::PAIRS[$back] ?? null;

        // Uma cor do tema entra pelo nome: o botão acompanha a variante da página e a troca de esquema sem conta nenhuma aqui.
        return [
            '--reabrir-fundo:' . ($pair === null ? $back : 'var(--' . (Themes::VARS[$back] ?? 'destaque') . ')'),
            '--reabrir-texto:' . ($pair === null ? (Color::contrast('#ffffff', $back) >= Color::contrast('#000000', $back) ? '#ffffff' : '#000000') : 'var(--' . Themes::VARS[$pair] . ')'),
            '--reabrir-tamanho:' . (self::SIZES[Data::str($b, 'size')] ?? self::SIZES['medium']),
            '--reabrir-sombra:' . (BlockStyle::SHADOWS[Data::str($b, 'shadow')] ?? 'none'),
            '--reabrir-baixo:' . Data::int($b, 'offset_bottom') . 'px',
            '--reabrir-lado:' . Data::int($b, 'offset_side') . 'px',
        ];
    }

    /**
     * O botão que reabre o aviso, preso a um canto. Fica escondido até o script assumir, porque sem script não há aviso para abrir.
     *
     * @param array<string, mixed> $theme
     * @param bool $preview na prévia não há aviso: ele aparece só para quem revisa ver como ficou
     */
    public static function reopen(array $theme, string $label, bool $preview): string
    {
        $b = array_replace(self::BUTTON, Data::map($theme, 'cookie_button'));
        if ($b['position'] === 'footer') {
            return '';
        }
        $label = htmlspecialchars($label);
        $icon = $b['show'] === 'icon';

        return '<button type="button" class="reabrir-cookies reabrir-' . ($b['position'] === 'bottom_left' ? 'esquerda' : 'direita') . ($icon ? ' reabrir-icone' : '') . '" data-abrir-consentimento' . ($icon ? ' aria-label="' . $label . '" title="' . $label . '"' : '') . ($preview ? ' disabled' : ' hidden') . '>'
            . ($icon ? '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 12.9A9 9 0 1 1 11.2 3.1a3.4 3.4 0 0 0 3.1 4.6 3.4 3.4 0 0 0 3.4 3.4 3.4 3.4 0 0 0 3.1 1.8z"/><path d="M8.5 9.5h.01M8 14.5h.01M12.5 12.5h.01M13.5 17h.01"/></svg>' : $label) . '</button>';
    }

    /**
     * Acha o cabeçalho no que o layout escreveu e diz como ele se comporta. O layout pode decidir por si, com data-topo="sticky",
     * ou só apontar qual elemento é, com data-topo. Sem nada disso, é o primeiro <header> antes do conteúdo.
     *
     * @param string $html a página montada pelo layout
     * @param string $position a do tema
     *
     * @return array{string, string, bool} a página, a posição que vale ("" quando nada fica preso) e se havia um cabeçalho para prender
     */
    public static function header(string $html, string $position): array
    {
        $main = stripos($html, '<main');
        $top = $main === false ? $html : substr($html, 0, $main);
        $found = preg_match('/<[a-z][^<>]*\sdata-topo(?:\s*=\s*["\']?([a-z]*)["\']?)?(?=[\s>\/])/i', $top, $m) === 1;
        $own = $m[1] ?? '';
        $position = in_array($own, self::POSITIONS, true) ? $own : $position;
        if (!in_array($position, ['sticky', 'fixed'], true)) {
            return [$html, '', true];
        }
        if (!$found) {
            $top = (string) preg_replace('/<header(?=[\s>])/i', '<header data-topo', $top, 1, $n);
            $found = $n === 1;
            $html = $main === false ? $top : $top . substr($html, $main);
        }

        return [$html, $found ? $position : '', $found];
    }
}
