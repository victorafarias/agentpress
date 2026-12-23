<?php

declare(strict_types=1);

namespace AgentPress\Site;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Limpa HTML escrito por agentes e pessoas. Nada que execute passa: script, evento, quadro ou estilo embutido. */
final class HtmlCleaner
{
    private const TEXT = ['p' => [], 'br' => [], 'hr' => [], 'h2' => ['id'], 'h3' => ['id'], 'h4' => ['id'], 'strong' => [], 'em' => [], 'b' => [], 'i' => [], 'u' => [], 's' => [], 'small' => [], 'sub' => [], 'sup' => [],
        'mark' => [], 'code' => [], 'pre' => [], 'kbd' => [], 'blockquote' => ['cite'], 'q' => [], 'cite' => [], 'abbr' => ['title'], 'ul' => [], 'ol' => ['start', 'reversed'], 'li' => [], 'dl' => [], 'dt' => [], 'dd' => [],
        'a' => ['href', 'title', 'target', 'rel'], 'time' => ['datetime'], 'span' => ['lang'], 'table' => [], 'caption' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'th' => ['scope', 'colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
        'figure' => [], 'figcaption' => [], 'img' => ['src', 'alt', 'width', 'height', 'loading']];
    /** Só no bloco de HTML livre: estrutura e classes, ainda sem nada que execute. */
    private const FREE = ['div' => [], 'section' => [], 'article' => [], 'aside' => [], 'header' => [], 'footer' => [], 'nav' => [], 'address' => [], 'details' => ['open'], 'summary' => [], 'picture' => [], 'source' => ['srcset', 'media', 'type', 'sizes'], 'h1' => ['id'], 'h5' => ['id'], 'h6' => ['id'],
        'meter' => ['value', 'min', 'max'], 'progress' => ['value', 'max'], 'button' => ['type'], 'audio' => ['src', 'controls'], 'video' => ['src', 'controls', 'poster', 'width', 'height', 'muted', 'loop']];

    private ?HtmlSanitizer $text = null;
    private ?HtmlSanitizer $free = null;

    /** Texto com formatação básica: campos e textos dos blocos. */
    public function clean(string $html): string
    {
        // Texto puro vira parágrafos, para o agente não precisar escrever HTML.
        if (!str_contains($html, '<')) {
            $parts = preg_split('/\R{2,}/u', trim(htmlspecialchars($html, ENT_NOQUOTES))) ?: [];
            $html = implode('', array_map(static fn (string $p): string => $p === '' ? '' : '<p>' . nl2br($p, false) . '</p>', $parts));
        }

        return self::plain(($this->text ??= self::sanitizer(self::TEXT, []))->sanitize($html));
    }

    /** Bloco de HTML livre. */
    public function free(string $html): string
    {
        return self::plain(($this->free ??= self::sanitizer(self::TEXT + self::FREE, ['class', 'id', 'title', 'lang', 'dir', 'role', 'aria-label', 'aria-hidden', 'aria-labelledby', 'aria-describedby']))->sanitize($html));
    }

    /** O limpador troca caracteres comuns por códigos. Estes não têm efeito no HTML e o agente relê o texto: voltam ao normal. */
    private static function plain(string $html): string
    {
        return trim(strtr($html, ['&#64;' => '@', '&#43;' => '+', '&#61;' => '=', '&#039;' => "'"]));
    }

    public static function safeLink(string $url): bool
    {
        $url = trim($url);

        return $url !== '' && preg_match('/[\x00-\x20\x7F]/', $url) !== 1 && preg_match('~^(https?://[^/\s]|/(?![/\\\\])|/$|#|\?|mailto:[^\s]+@|tel:[+0-9(). -]+$)~i', $url) === 1;
    }

    /**
     * @param array<string, list<string>> $elements
     * @param list<string> $everywhere
     */
    private static function sanitizer(array $elements, array $everywhere): HtmlSanitizer
    {
        $c = (new HtmlSanitizerConfig())
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes([])
            ->allowRelativeMedias()
            ->withMaxInputLength(500_000);
        foreach ($elements as $tag => $attrs) {
            $c = $c->allowElement($tag, [...$attrs, ...$everywhere]);
        }
        foreach (['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'link', 'meta', 'base'] as $tag) {
            $c = $c->dropElement($tag);
        }

        return new HtmlSanitizer($c);
    }
}
