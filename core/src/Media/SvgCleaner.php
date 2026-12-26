<?php

declare(strict_types=1);

namespace AgentPress\Media;

/**
 * Reescreve um SVG só com desenho: sem script, evento, link externo, folha de estilo nem entidades.
 * O estilo que o desenho trazia vira atributo comum. Se só sumisse, dois ícones que mudam apenas de cor ficariam iguais.
 */
final class SvgCleaner
{
    private const ELEMENTS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'symbol', 'use', 'title', 'desc'];
    private const ATTRIBUTES = ['id', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'width', 'height', 'viewbox', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'stroke-opacity', 'opacity', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod', 'clip-path', 'clip-rule', 'clippathunits', 'mask', 'maskunits', 'patternunits',
        'patterntransform', 'preserveaspectratio', 'text-anchor', 'font-family', 'font-size', 'font-weight', 'letter-spacing', 'dominant-baseline', 'dx', 'dy', 'role', 'aria-label', 'color'];
    /** O que uma regra de estilo pode dizer: só o que também existe como atributo do desenho. */
    private const STYLES = ['fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'stroke-opacity', 'opacity', 'stop-color', 'stop-opacity', 'clip-path', 'clip-rule', 'mask', 'text-anchor', 'font-family', 'font-size', 'font-weight', 'letter-spacing', 'dominant-baseline', 'color', 'display', 'visibility'];
    private const MAX_RULES = 500;

    public static function clean(string $svg): ?string
    {
        $doc = self::document($svg);
        $xml = $doc?->saveXML($doc->documentElement);

        return is_string($xml) ? $xml : null;
    }

    /** O mesmo desenho limpo, ainda como árvore. */
    public static function document(string $svg): ?\DOMDocument
    {
        if (stripos($svg, '<!doctype') !== false || stripos($svg, '<!entity') !== false) {
            $svg = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/i', '', $svg);
            if (stripos($svg, '<!entity') !== false) {
                return null;
            }
        }
        $doc = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $doc->documentElement;
        if (!$ok || $root === null || strtolower($root->localName ?? '') !== 'svg') {
            return null;
        }
        $out = new \DOMDocument('1.0', 'UTF-8');
        $sheet = '';
        foreach ($doc->getElementsByTagNameNS('*', 'style') as $style) {
            $sheet .= $style->textContent . "\n";
        }
        $copy = self::copy($root, $out, self::rules($sheet));
        if ($copy === null) {
            return null;
        }
        $out->appendChild($copy);

        return $out;
    }

    /**
     * As regras simples de uma folha de estilo: por elemento, classe ou id. O resto (animação, tela, importação) não entra.
     *
     * @return list<array{string, string, int, array<string, string>}> elemento, classe ou id, peso e declarações, na ordem em que valem
     */
    private static function rules(string $css): array
    {
        $css = (string) preg_replace(['~/\*.*?\*/~s', '~<!--|-->~'], '', $css);
        // Bloco com outro dentro (@media, @keyframes) sai inteiro.
        $css = (string) preg_replace('~@[^{};]*(;|\{(?:[^{}]|\{[^{}]*\})*\})~', '', $css);
        $out = [];
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $found, PREG_SET_ORDER);
        foreach (array_slice($found, 0, self::MAX_RULES) as [, $selectors, $body]) {
            $set = self::declarations($body);
            foreach ($set === [] ? [] : explode(',', $selectors) as $sel) {
                if (preg_match('/^\s*([a-z][a-z0-9]*)?([.#][\w-]+)?\s*$/iD', $sel, $m) === 1 && trim($sel) !== '') {
                    $mark = $m[2] ?? '';
                    $out[] = [strtolower($m[1] ?? ''), $mark, ($mark === '' ? 0 : ($mark[0] === '#' ? 4 : 2)) + (($m[1] ?? '') === '' ? 0 : 1), $set];
                }
            }
        }
        // A ordenação do PHP mantém a ordem de quem empata: a última regra escrita vence, como no navegador.
        usort($out, static fn (array $a, array $b): int => $a[2] <=> $b[2]);

        return $out;
    }

    /** @return array<string, string> */
    private static function declarations(string $body): array
    {
        $out = [];
        foreach (explode(';', $body) as $d) {
            [$k, $v] = array_map(trim(...), explode(':', $d, 2) + [1 => '']);
            $k = strtolower($k);
            $v = trim((string) preg_replace('/!\s*important$/iD', '', $v));
            if ($v !== '' && in_array($k, self::STYLES, true) && self::harmless($v)) {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /** Sem endereço de fora e sem nada que pareça código. */
    private static function harmless(string $v): bool
    {
        return (stripos($v, 'url(') === false || preg_match('/^url\(\s*["\']?#[\w-]+["\']?\s*\)$/iD', $v) === 1) && stripos($v, 'javascript:') === false && !str_contains($v, '\\');
    }

    /** @param list<array{string, string, int, array<string, string>}> $rules */
    private static function copy(\DOMElement $el, \DOMDocument $out, array $rules): ?\DOMElement
    {
        $name = $el->localName ?? '';
        // O link sai, o desenho dentro dele fica: vira um grupo comum.
        $name = strtolower($name) === 'a' ? 'g' : $name;
        if (!in_array(strtolower($name), self::ELEMENTS, true) || !in_array($el->namespaceURI, ['http://www.w3.org/2000/svg', null], true)) {
            return null;
        }
        $new = $out->createElementNS('http://www.w3.org/2000/svg', $name);
        /** @var \DOMAttr $a */
        foreach ($el->attributes as $a) {
            $k = strtolower($a->nodeName);
            $v = trim($a->value);
            if ($k === 'href' || $k === 'xlink:href') {
                if (preg_match('/^#[\w-]+$/D', $v) === 1) {
                    $new->setAttribute('href', $v);
                }
                continue;
            }
            if ((!in_array($k, self::ATTRIBUTES, true) && !in_array($k, self::STYLES, true)) || !self::harmless($v)) {
                continue;
            }
            $new->setAttribute($a->localName ?? $k, $v);
        }
        $classes = preg_split('/\s+/', $el->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($rules as [$tag, $mark, , $set]) {
            if (($tag === '' || $tag === strtolower($name)) && ($mark === '' || ($mark[0] === '#' ? $el->getAttribute('id') === substr($mark, 1) : in_array(substr($mark, 1), $classes, true)))) {
                foreach ($set as $k => $v) {
                    $new->setAttribute($k, $v);
                }
            }
        }
        foreach (self::declarations($el->getAttribute('style')) as $k => $v) {
            $new->setAttribute($k, $v);
        }
        foreach ($el->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $c = self::copy($child, $out, $rules);
                if ($c !== null) {
                    $new->appendChild($c);
                }
            } elseif ($child instanceof \DOMText && in_array(strtolower($name), ['text', 'tspan', 'title', 'desc'], true)) {
                $new->appendChild($out->createTextNode($child->data));
            }
        }

        return $new;
    }
}
