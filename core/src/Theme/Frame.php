<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;
use AgentPress\Support\Text;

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
    public const BUTTON = ['position' => 'footer', 'show' => 'icon', 'size' => 'medium', 'background' => 'primary', 'shadow' => 'small', 'offset_bottom' => 16, 'offset_side' => 16] + self::QUIET;
    /**
     * with_bottom_bar é o que ele faz quando algo ocupa o lugar dele no pé da tela: sobe, troca de lado se o outro estiver livre, ou fica.
     * other_buttons é o destino dos outros que reabrem o aviso, como o link do rodapé: com um botão preso à tela, eles sobram.
     */
    public const CHOICES = ['position' => ['footer', 'bottom_left', 'bottom_right'], 'show' => ['icon', 'text'], 'size' => ['small', 'medium', 'large'], 'shadow' => ['none', 'small', 'medium', 'large'], 'with_bottom_bar' => ['rise', 'other_side', 'stay'], 'other_buttons' => ['hide', 'keep']];
    public const LIMITS = ['offset_bottom' => 200, 'offset_side' => 100];
    /** Texto do botão. Mais do que isto não cabe em um canto do celular. */
    public const MAX_LABEL = 60;
    /** Fundo nenhum: o ícone ou o texto fica na cor do texto da página, com um contorno na cor do fundo dela. */
    public const CLEAR = 'transparent';
    /** O que um tipo de página pode ter diferente do site, em theme.templates. As mesmas opções existem em page_style, para uma página só. */
    public const PER_TEMPLATE = ['header_position', 'top_space'];
    /** Opções do botão que só vão para o tema quando saem do comum: um tema de antes delas continua igual no histórico. */
    private const QUIET = ['label' => '', 'with_bottom_bar' => 'rise', 'other_buttons' => 'hide'];
    private const MAX_TEMPLATES = 60;
    /** O menor já é um alvo que o dedo acerta. */
    private const SIZES = ['small' => '2.75rem', 'medium' => '3.25rem', 'large' => '4rem'];
    /** fundo => o texto que o tema já garante legível sobre ele, em qualquer esquema de cor. "line" fica de fora: nenhum par a confere. */
    private const PAIRS = ['background' => 'text', 'surface' => 'text', 'text' => 'background', 'text_soft' => 'background', 'primary' => 'on_primary', 'on_primary' => 'primary', 'link' => 'background', 'accent' => 'on_accent', 'on_accent' => 'accent'];

    /**
     * O que esta página decidiu no lugar do site. Vale a página; depois, o modelo mais específico dela. Vazio: vale o site inteiro.
     *
     * @param array<string, mixed> $theme
     * @param string $option uma das de PER_TEMPLATE
     */
    public static function own(array $theme, PageState $s, string $option): string
    {
        return Data::str($s->style, $option) ?: self::ofTemplate($theme, $s, $option);
    }

    /** @param array<string, mixed> $theme */
    public static function ofTemplate(array $theme, PageState $s, string $option): string
    {
        $all = Data::map($theme, 'templates');
        foreach ($s->templates as $name) {
            $v = Data::str(Data::map($all, $name), $option);
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    }

    /**
     * Junta o pedido ao que cada tipo de página já tem de próprio. Muda só o que veio; null tira.
     *
     * @param array<string, mixed> $now
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, array<string, string>>
     */
    public static function templates(array $now, mixed $in, array &$problems): array
    {
        $out = [];
        foreach ($now as $name => $own) {
            $out[$name] = array_map(Data::toStr(...), Data::toMap($own));
        }
        if ($in === null) {
            return [];
        }
        if (!is_array($in)) {
            $problems[] = ['field' => 'templates', 'problem' => 'use an object: {"archive": {"header_position": "fixed", "top_space": "none"}}. null removes them all'];

            return $out;
        }
        $accepted = array_intersect_key(Themes::shapes(), array_flip(self::PER_TEMPLATE));
        foreach (Data::toMap($in) as $name => $own) {
            if ($name === 'layout' || !Templates::validName($name)) {
                $problems[] = ['field' => 'templates.' . $name, 'problem' => $name === 'layout' ? 'the layout is on every page. For the whole site, use shape' : 'use the name of a template: ' . implode(', ', array_diff(Templates::BASE, ['layout'])) . ', entry:<type>, archive:<type> or custom-<name>'];
                continue;
            }
            if ($own !== null && !is_array($own)) {
                $problems[] = ['field' => 'templates.' . $name, 'problem' => 'use an object with ' . implode(' and ', self::PER_TEMPLATE) . ', or null to remove what it has'];
                continue;
            }
            foreach ($own === null ? array_fill_keys(self::PER_TEMPLATE, null) : Data::toMap($own) as $k => $v) {
                if (!isset($accepted[$k])) {
                    $problems[] = ['field' => "templates.$name.$k", 'problem' => 'unknown. Use: ' . implode(', ', self::PER_TEMPLATE) . '. The rest of shape is the same in the whole site'];
                } elseif ($v === null || $v === '') {
                    unset($out[$name][$k]);
                } elseif (is_string($v) && in_array($v, $accepted[$k], true)) {
                    $out[$name][$k] = $v;
                } else {
                    $problems[] = ['field' => "templates.$name.$k", 'problem' => 'use one of: ' . implode(', ', $accepted[$k]) . '. null goes back to the one of the site'];
                }
            }
        }
        $out = array_filter($out, static fn (array $own): bool => $own !== []);
        if (count($out) > self::MAX_TEMPLATES) {
            $problems[] = ['field' => 'templates', 'problem' => 'up to ' . self::MAX_TEMPLATES];
        }
        ksort($out);

        return $out;
    }

    /** @return list<string> as cores do tema que servem de fundo para o botão */
    public static function backgrounds(): array
    {
        return array_keys(self::PAIRS);
    }

    /**
     * Junta o pedido ao que o botão já tem. Muda só o que veio; null volta tudo ao começo.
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
                $k === 'label' => $v === null || (is_string($v) && mb_strlen(self::plain($v)) <= self::MAX_LABEL) ? '' : 'use a plain text of up to ' . self::MAX_LABEL . ' characters. "" goes back to the text of the system',
                $k === 'background' => is_string($v) && ($v === self::CLEAR || isset(self::PAIRS[$v]) || (str_starts_with($v, '#') && Color::normalize($v) !== null)) ? '' : 'use a color of the theme (' . implode(', ', self::backgrounds()) . '), #rrggbb or ' . self::CLEAR . '. The color of the icon or text over it is chosen by the site',
                default => 'unknown. Use: ' . implode(', ', array_keys(self::BUTTON)),
            };
            if ($why !== '') {
                $problems[] = ['field' => 'cookie_button.' . $k, 'problem' => $why];
                continue;
            }
            $now[$k] = match ($k) {
                'background' => is_string($v) ? Color::normalize($v) ?? $v : $v,
                'label' => is_string($v) ? self::plain($v) : '',
                default => $v,
            };
        }

        return $now;
    }

    /**
     * Só o que saiu do comum vai para o tema.
     *
     * @param array<string, mixed> $button
     *
     * @return array<string, mixed>
     */
    public static function kept(array $button): array
    {
        $own = array_filter($button, static fn (mixed $v, string $k): bool => $v !== (self::QUIET[$k] ?? null), ARRAY_FILTER_USE_BOTH);

        return array_replace(self::BUTTON, $own) === self::BUTTON ? [] : $own;
    }

    /** Uma linha só, sem marcas invisíveis. */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Text::clean($text)));
    }

    /**
     * O texto que o dono deu ao botão, onde quer que ele fique. Vazio: vale o do sistema, no idioma do site.
     *
     * @param array<string, mixed> $theme
     */
    public static function label(array $theme): string
    {
        return Data::str($theme, 'cookie_button.label');
    }

    /**
     * Se o botão preso a um canto toma o lugar dos outros que reabrem o aviso.
     *
     * @param array<string, mixed> $theme
     */
    public static function alone(array $theme): bool
    {
        $b = array_replace(self::BUTTON, Data::map($theme, 'cookie_button'));

        return $b['position'] !== 'footer' && $b['other_buttons'] === 'hide';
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
        $clear = $back === self::CLEAR;
        $pair = $clear ? 'text' : self::PAIRS[$back] ?? null;

        // Uma cor do tema entra pelo nome: o botão acompanha a variante da página e a troca de esquema sem conta nenhuma aqui.
        return [
            '--reabrir-fundo:' . ($clear || $pair === null ? $back : 'var(--' . (Themes::VARS[$back] ?? 'destaque') . ')'),
            '--reabrir-texto:' . ($pair === null ? (Color::contrast('#ffffff', $back) >= Color::contrast('#000000', $back) ? '#ffffff' : '#000000') : 'var(--' . Themes::VARS[$pair] . ')'),
            '--reabrir-tamanho:' . (self::SIZES[Data::str($b, 'size')] ?? self::SIZES['medium']),
            // Sem fundo, a sombra desenharia uma caixa vazia.
            '--reabrir-sombra:' . ($clear ? 'none' : BlockStyle::SHADOWS[Data::str($b, 'shadow')] ?? 'none'),
            '--reabrir-baixo:' . Data::int($b, 'offset_bottom') . 'px',
            '--reabrir-lado:' . Data::int($b, 'offset_side') . 'px',
        ];
    }

    /**
     * O botão que reabre o aviso, preso a um canto. Fica escondido até o script assumir, porque sem script não há aviso para abrir.
     *
     * @param array<string, mixed> $theme
     * @param string $label o do sistema, para quando o dono não escreveu outro
     * @param bool $preview na prévia não há aviso: ele aparece só para quem revisa ver como ficou
     */
    public static function reopen(array $theme, string $label, bool $preview): string
    {
        $b = array_replace(self::BUTTON, Data::map($theme, 'cookie_button'));
        if ($b['position'] === 'footer') {
            return '';
        }
        $label = htmlspecialchars(self::label($theme) ?: $label);
        $marks = ['other_side' => ' data-com-barra="outro-lado"', 'stay' => ' data-com-barra="ficar"'][Data::str($b, 'with_bottom_bar')] ?? '';
        $marks .= self::alone($theme) ? '' : ' data-outros="manter"';
        $icon = $b['show'] === 'icon';

        return '<button type="button" class="reabrir-cookies reabrir-' . ($b['position'] === 'bottom_left' ? 'esquerda' : 'direita') . ($icon ? ' reabrir-icone' : '') . ($b['background'] === self::CLEAR ? ' reabrir-transparente' : '') . '" data-abrir-consentimento' . $marks . ($icon ? ' aria-label="' . $label . '" title="' . $label . '"' : '') . ($preview ? ' disabled' : ' hidden') . '>'
            . ($icon ? '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 12.9A9 9 0 1 1 11.2 3.1a3.4 3.4 0 0 0 3.1 4.6 3.4 3.4 0 0 0 3.4 3.4 3.4 3.4 0 0 0 3.1 1.8z"/><path d="M8.5 9.5h.01M8 14.5h.01M12.5 12.5h.01M13.5 17h.01"/></svg>' : $label) . '</button>';
    }

    /**
     * Acha o cabeçalho no que o layout escreveu e diz como ele se comporta. O layout pode decidir por si, com data-topo="sticky",
     * ou só apontar qual elemento é, com data-topo. Sem nada disso, é o primeiro <header> antes do conteúdo.
     *
     * @param string $html a página montada pelo layout
     * @param string $position a do tema
     * @param string $own a que a página ou o modelo dela escolheu: vale mais do que a do layout, que é do site inteiro
     *
     * @return array{string, string, bool} a página, a posição que vale ("" quando nada fica preso) e se havia um cabeçalho para prender
     */
    public static function header(string $html, string $position, string $own = ''): array
    {
        $main = stripos($html, '<main');
        $top = $main === false ? $html : substr($html, 0, $main);
        $found = preg_match('/<[a-z][^<>]*\sdata-topo(?:\s*=\s*["\']?([a-z]*)["\']?)?(?=[\s>\/])/i', $top, $m) === 1;
        foreach ([$own, $m[1] ?? ''] as $choice) {
            if (in_array($choice, self::POSITIONS, true)) {
                $position = $choice;
                break;
            }
        }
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
