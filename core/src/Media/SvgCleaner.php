<?php

declare(strict_types=1);

namespace AgentPress\Media;

/** Reescreve um SVG só com desenho: sem script, evento, link externo, estilo embutido nem entidades. */
final class SvgCleaner
{
    private const ELEMENTS = ['svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'symbol', 'use', 'title', 'desc'];
    private const ATTRIBUTES = ['id', 'd', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'width', 'height', 'viewbox', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'stroke-opacity', 'opacity', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod', 'clip-path', 'clip-rule', 'clippathunits', 'mask', 'maskunits', 'patternunits',
        'patterntransform', 'preserveaspectratio', 'text-anchor', 'font-family', 'font-size', 'font-weight', 'letter-spacing', 'dominant-baseline', 'dx', 'dy', 'role', 'aria-label', 'color'];

    public static function clean(string $svg): ?string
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
        $copy = self::copy($root, $out);
        if ($copy === null) {
            return null;
        }
        $out->appendChild($copy);
        $xml = $out->saveXML($copy);

        return $xml === false ? null : $xml;
    }

    private static function copy(\DOMElement $el, \DOMDocument $out): ?\DOMElement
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
            if (!in_array($k, self::ATTRIBUTES, true) || (stripos($v, 'url(') !== false && preg_match('/^url\(\s*["\']?#[\w-]+["\']?\s*\)$/iD', $v) !== 1) || stripos($v, 'javascript:') !== false) {
                continue;
            }
            $new->setAttribute($a->localName ?? $k, $v);
        }
        foreach ($el->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $c = self::copy($child, $out);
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
