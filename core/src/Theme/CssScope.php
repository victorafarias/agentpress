<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/**
 * Isola o CSS de um componente. Cada elemento do template recebe o atributo do componente, e cada seletor
 * passa a exigir esse atributo no elemento final: a regra não alcança nada fora do próprio componente.
 *
 * O CSS do site inteiro passa pela mesma leitura, com outra regra: alcança tudo, menos o aviso de cookies. São duas folhas:
 * a de base (theme.base_css), carregada antes dos componentes, e a de ajustes (theme.custom_css), carregada depois.
 */
final class CssScope
{
    private const MAX = 60_000;
    private const NESTED = ['media', 'supports', 'container'];
    /** Declarado em component.json: o componente pode ficar preso à tela. */
    public const FIXED = 'fixed-overlay';
    /** Abaixo da barra da prévia (45) e do aviso de cookies (50), que nada do site pode cobrir. */
    private const MAX_LAYER = 40;
    /**
     * Vai no elemento final de cada seletor da folha de ajustes. Protege o aviso, que tem as próprias opções, e pesa o mesmo que a marca de um componente:
     * com o mesmo seletor escrito nos dois lugares, vale o do site, que é carregado depois.
     */
    private const OUTSIDE = ':not(.consentimento,.consentimento *)';
    /** O mesmo na folha de base, sem peso nenhum: com o mesmo seletor escrito nos dois lugares, vale o do componente. */
    private const BENEATH = ':where(:not(.consentimento,.consentimento *))';
    /** Em html ou body, estas propriedades soltam da tela tudo que é preso a ela: o aviso de cookies iria parar no fim da página. */
    private const UNPINS = ['transform', 'translate', 'rotate', 'scale', 'perspective', 'filter', '-webkit-filter', 'backdrop-filter', '-webkit-backdrop-filter', 'contain', 'container', 'container-type', 'content-visibility', 'will-change', 'offset', 'offset-path', 'animation', 'animation-name', '-webkit-animation', '-webkit-animation-name'];

    private int $i = 0;
    private int $len;
    /** @var array<string, string> */
    private array $frames = [];

    /** O que o elemento final de cada seletor ganha. */
    private readonly string $mark;
    /** Se a regra sendo lida pode valer para html ou body. */
    private bool $root = false;

    /**
     * @param bool $site o CSS do site inteiro, sem componente nenhum em volta
     * @param bool $base a folha dele que vem antes dos componentes
     */
    private function __construct(private readonly string $css, private readonly string $id, private readonly bool $fixed, private readonly bool $site = false, bool $base = false)
    {
        $this->mark = $site ? ($base ? self::BENEATH : self::OUTSIDE) : '[' . self::mark($id) . ']';
        $this->len = strlen($css);
    }

    /** O atributo que prende o estilo ao componente. Curto e sempre com o mesmo tamanho, porque vai em cada elemento da página. */
    public static function mark(string $id): string
    {
        return 'data-k-' . substr(hash('sha256', $id), 0, 8);
    }

    /**
     * @param list<string> $capabilities o que component.json declarou
     *
     * @throws TemplateError
     */
    public static function compile(string $css, string $id, array $capabilities = []): string
    {
        $clean = self::clean($css);
        if (preg_match_all('/@(?:-webkit-)?keyframes\s+([\w-]+)/i', $clean, $m) > 0) {
            $names = [];
            foreach ($m[1] as $n) {
                $names[$n] = 'k-' . $id . '-' . $n;
            }
        }
        $s = new self($clean, $id, in_array(self::FIXED, $capabilities, true));
        $s->frames = $names ?? [];

        return $s->rules(true);
    }

    /**
     * O CSS do site inteiro: alcança o layout, os blocos do sistema, os do site e os de plugins. As animações ficam com o nome escrito,
     * para um componente poder usá-las.
     *
     * @param bool $base a folha de base, em que o componente ganha do mesmo seletor
     *
     * @throws TemplateError
     */
    public static function site(string $css, bool $base = false): string
    {
        return (new self(self::clean($css), '', false, true, $base))->rules(true);
    }

    /** @throws TemplateError */
    private static function clean(string $css): string
    {
        if (strlen($css) > self::MAX) {
            throw new TemplateError('the CSS is larger than ' . intdiv(self::MAX, 1000) . ' KB');
        }
        $end = stripos($css, '</');
        if ($end !== false) {
            throw new TemplateError('the CSS cannot contain "</"', substr_count(substr($css, 0, $end), "\n") + 1);
        }

        return CssText::withoutComments($css);
    }

    /** Marca os elementos escritos no template, sem tocar no que está dentro de {{ }}, {% %} ou {# #}. */
    public static function stamp(string $twig, string $id): string
    {
        $parts = preg_split('/(\{\{.*?\}\}|\{%.*?%\}|\{#.*?#\})/s', $twig, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $n => $p) {
            if ($n % 2 === 0) {
                $parts[$n] = preg_replace('/<([a-zA-Z][a-zA-Z0-9-]*)(?=[\s>\/]|$)/', '<$1 ' . self::mark($id), $p);
            }
        }

        return implode('', $parts);
    }

    private function fail(string $why): never
    {
        throw new TemplateError($why, substr_count(substr($this->css, 0, $this->i), "\n") + 1);
    }

    private function refuse(string $name, string $why): never
    {
        $this->fail($name === 'font-face' ? '"@font-face" is not accepted here because the system writes it. Use only the family name, in font-family. ' . Fonts::HOW : '"@' . $name . '" is not allowed ' . $why);
    }

    private function rules(bool $top): string
    {
        $out = '';
        while ($this->i < $this->len) {
            $head = $this->until('{};');
            $c = $this->css[$this->i] ?? '';
            $head = trim($head);
            if ($c === '}') {
                if ($top) {
                    $this->fail('there is a "}" without its "{"');
                }
                ++$this->i;

                return $out;
            }
            if ($c === '' || $c === ';') {
                ++$this->i;
                if ($head !== '') {
                    $this->fail(str_starts_with($head, '@') ? '"' . strtok($head, ' ') . '" is not allowed ' . $this->where() : 'expected "{" after "' . mb_substr($head, 0, 40) . '"');
                }
                continue;
            }
            ++$this->i;
            if ($head === '') {
                $this->fail('a rule has no selector');
            }
            if ($head[0] === '@') {
                $out .= $this->at($head);
            } else {
                $out .= $this->declarations($this->selectors($head));
            }
        }
        if (!$top) {
            $this->fail('a "}" is missing');
        }

        return $out;
    }

    private function at(string $head): string
    {
        $name = strtolower((string) preg_replace('/^@([\w-]+).*$/s', '$1', $head));
        if (in_array($name, self::NESTED, true)) {
            return $head . '{' . $this->rules(false) . '}';
        }
        if ($name === 'keyframes' || $name === '-webkit-keyframes') {
            $n = trim(substr($head, strlen($name) + 1));
            $this->root = false;
            $body = '';
            while (true) {
                $step = trim($this->until('{}'));
                $c = $this->css[$this->i] ?? '';
                ++$this->i;
                if ($c === '}') {
                    break;
                }
                if ($c === '' || preg_match('/^(from|to|[\d.]+%)(\s*,\s*(from|to|[\d.]+%))*$/iD', $step) !== 1) {
                    $this->fail('invalid keyframe step "' . mb_substr($step, 0, 30) . '"');
                }
                $body .= $step . '{' . $this->properties() . '}';
            }

            return '@keyframes ' . ($this->frames[$n] ?? $n) . '{' . $body . '}';
        }
        $this->refuse($name, $this->where() . '. Use @media, @supports, @container or @keyframes');
    }

    private function where(): string
    {
        return $this->site ? 'in the CSS of the site' : 'in a component';
    }

    /** Corpo de uma regra, com regras aninhadas (&) já expandidas. */
    private function declarations(string $selector): string
    {
        $own = $nested = '';
        $root = $this->root;
        while (true) {
            $part = $this->until(';{}');
            $c = $this->css[$this->i] ?? '';
            ++$this->i;
            $part = trim($part);
            if ($c === '{') {
                if ($part === '') {
                    $this->fail('a rule has no selector');
                }
                if ($part[0] === '@') {
                    $name = strtolower((string) preg_replace('/^@([\w-]+).*$/s', '$1', $part));
                    if (!in_array($name, self::NESTED, true)) {
                        $this->refuse($name, 'here');
                    }
                    $nested .= $part . '{' . $this->declarations($selector) . '}';
                } else {
                    $full = [];
                    foreach (self::split($part) as $s) {
                        $s = trim($s);
                        foreach (self::split($selector) as $parent) {
                            // O pai já está marcado; a marca do elemento final é refeita abaixo.
                            $parent = str_replace($this->mark, '', trim($parent));
                            $with = CssText::outside($s, static fn (string $p): string => str_replace('&', $parent, $p));
                            $full[] = $with !== $s ? $with : $parent . ' ' . $s;
                        }
                    }
                    $nested .= $this->declarations($this->selectors(implode(',', $full)));
                }
                $this->root = $root;
                continue;
            }
            if ($part !== '') {
                $own .= $this->property($part);
            }
            if ($c === '}') {
                break;
            }
            if ($c === '') {
                $this->fail('a "}" is missing');
            }
        }

        return ($own === '' ? '' : $selector . '{' . $own . '}') . $nested;
    }

    private function properties(): string
    {
        $out = '';
        while (true) {
            $part = trim($this->until(';}'));
            $c = $this->css[$this->i] ?? '';
            ++$this->i;
            if ($part !== '') {
                $out .= $this->property($part);
            }
            if ($c === '}') {
                return $out;
            }
            if ($c === '') {
                $this->fail('a "}" is missing');
            }
        }
    }

    private function property(string $d): string
    {
        if (preg_match('/^(--[\w-]+|-?[a-zA-Z][\w-]*)\s*:\s*(.+)$/sD', $d, $m) !== 1) {
            $this->fail('invalid declaration "' . mb_substr($d, 0, 50) . '"');
        }
        // O nome de uma variável distingue maiúsculas: mudar aqui deixaria o var() dela sem par.
        $name = str_starts_with($m[1], '--') ? $m[1] : strtolower($m[1]);
        $value = trim($m[2]);
        $plain = strtolower((string) preg_replace('/\\\\([0-9a-f]{1,6}\s?|.)/i', '?', $value));
        if (in_array($name, ['behavior', '-moz-binding'], true) || str_contains($plain, 'expression(') || str_contains($plain, 'image-set(') || str_contains($value, '\\') && $name !== 'content') {
            $this->fail('"' . $name . '" has a value that is not allowed');
        }
        if (preg_match_all('/url\(\s*["\']?([^"\')]*)/i', $value, $u) > 0) {
            foreach ($u[1] as $url) {
                if (preg_match('~^(/media/|data:image/(png|jpeg|webp|gif|svg\+xml)[;,])~i', $url) !== 1) {
                    $this->fail('url() accepts only images of this site (/media/...) or data:image');
                }
            }
        }
        if ($name === 'position' && str_contains($plain, 'fixed') && !$this->fixed) {
            $this->fail($this->site ? '"position: fixed" is not allowed in the CSS of the site. To keep the header on the screen use shape.header_position; for the button that reopens the cookie notice, cookie_button; for a block, its "style": {"position": "floating"} or "top_bar"' : '"position: fixed" is not allowed: a component stays in its own place. Use sticky. A plugin component that really overlays the page declares "capabilities": ["' . self::FIXED . '"] in component.json');
        }
        if ($name === 'position' && preg_match('/\b(var|env|attr)\(/', $plain) === 1) {
            // O valor viria de outra declaração, sem passar pela conferência de cima.
            $this->fail('"position" needs a plain value, such as relative or sticky');
        }
        if ($name === 'z-index' && ($this->fixed || $this->site) && (preg_match('/^(auto|-?\d{1,4})(\s*!important)?$/D', $plain, $z) !== 1 || (int) $z[1] > self::MAX_LAYER)) {
            // Um valor que só o navegador calcula, como var(), poderia passar por cima do aviso de cookies.
            $this->fail(($this->site ? '' : 'with "' . self::FIXED . '", ') . 'z-index is a plain number up to ' . self::MAX_LAYER . ' or auto: nothing covers the cookie notice nor the preview bar');
        }
        if ($this->site) {
            $this->shared($name, $plain);
        }
        if (in_array($name, ['animation', 'animation-name', '-webkit-animation', '-webkit-animation-name'], true)) {
            foreach ($this->frames as $from => $to) {
                $value = (string) preg_replace('/(?<![\w-])' . preg_quote($from, '/') . '(?![\w-])/', $to, $value);
            }
        }

        return $name . ':' . $value . ';';
    }

    /** O que o CSS do site não muda, com o lugar certo para cada coisa. */
    private function shared(string $name, string $plain): void
    {
        if (str_starts_with($name, '--aviso-')) {
            $this->fail('"' . $name . '" belongs to the cookie notice. Use the settings consent.colors, consent.buttons and consent.card');
        }
        if (!$this->root) {
            return;
        }
        if (in_array($name, array_map(static fn (string $n): string => '--' . $n, Themes::VARS), true)) {
            // Trocar aqui passaria sem a conferência de contraste e sem o outro esquema de cor saber.
            $this->fail('"' . $name . '" for the whole site comes from "color" or "variants", where the contrast is checked. Here, set it on a class, such as .site-topo');
        }
        if (in_array($name, self::UNPINS, true) && preg_match('/^(none|normal|auto|visible|initial|unset)(\s*!important)?$/D', $plain) !== 1) {
            $this->fail('"' . $name . '" on html or body would take the cookie notice and everything else that is fixed off the screen. Start the selector with another element or a class, such as main or .miolo');
        }
    }

    private function selectors(string $list): string
    {
        $this->root = false;
        $out = [];
        foreach (self::split($list) as $s) {
            $out[] = $this->selector(trim(CssText::outside($s, static fn (string $p): string => (string) preg_replace('/\s+/', ' ', $p))));
        }

        return implode(',', $out);
    }

    private function selector(string $s): string
    {
        if ($s === '') {
            $this->fail('empty selector');
        }
        if ($this->site && preg_match('/[.#]consentimento|\[\s*data-(?:consentimento|decidir|fechar-aviso|escolhas)/i', $s) === 1) {
            $this->fail('the cookie notice is not styled here. Use the settings consent.layout, consent.colors, consent.fonts, consent.buttons and consent.card. For the button that reopens it: .reabrir-cookies or [data-abrir-consentimento]');
        }
        if (!$this->site && preg_match('/(^|[\s>+~,(])(html|body|:root)\b/i', $s) === 1) {
            $this->fail('a component cannot style "' . $s . '". Use :scope for its outer element');
        }
        // Acha o começo do último elemento, sem se confundir com o que está entre aspas, colchetes ou parênteses.
        $plain = CssText::masked($s);
        $depth = 0;
        $last = 0;
        for ($i = 0, $n = strlen($s); $i < $n; ++$i) {
            $c = $plain[$i];
            if ($c === '(' || $c === '[') {
                ++$depth;
            } elseif ($c === ')' || $c === ']') {
                --$depth;
            } elseif ($depth === 0 && str_contains(' >+~', $c)) {
                $last = $i + 1;
            }
        }
        $before = substr($s, 0, $last);
        $end = substr($s, $last);
        if ($this->site) {
            if (preg_match('/:scope\b/', $s) === 1) {
                $this->fail('":scope" only means something in the CSS of a component or template. Here, use the class of the block, such as .k-core-hero');
            }
            // Só não alcança html nem body o que começa por outro elemento ou por uma classe que nenhum dos dois tem. Um pseudoelemento também não os prende.
            $this->root = $this->root || (!str_contains($end, '::') && preg_match('/^(?!(?:html|body)\b)[a-z][\w-]*|^\.(?!tipo-)[\w-]+|^#/i', $end) !== 1);
        }
        $root = '.k-' . $this->id;
        $before = (string) preg_replace('/:scope\b/', $root, $before);
        if (str_contains($end, ':scope')) {
            return $before . (string) preg_replace('/:scope\b/', $root, $end);
        }
        $cut = strlen($end);
        $plain = substr($plain, $last);
        for ($i = 0, $depth = 0, $n = strlen($end); $i < $n; ++$i) {
            $c = $plain[$i];
            if ($c === '[') {
                ++$depth;
            } elseif ($c === ']') {
                --$depth;
            } elseif ($c === ':' && $depth === 0) {
                $cut = $i;
                break;
            }
        }

        return $before . substr($end, 0, $cut) . $this->mark . substr($end, $cut);
    }

    /** @return list<string> separa por vírgula, fora de aspas, parênteses e colchetes */
    private static function split(string $s): array
    {
        $out = [''];
        $depth = 0;
        $plain = CssText::masked($s);
        for ($i = 0, $n = strlen($s); $i < $n; ++$i) {
            $c = $plain[$i];
            if ($c === '(' || $c === '[') {
                ++$depth;
            } elseif ($c === ')' || $c === ']') {
                --$depth;
            } elseif ($c === ',' && $depth === 0) {
                $out[] = '';
                continue;
            }
            $out[count($out) - 1] .= $s[$i];
        }

        return $out;
    }

    /** Lê até um dos caracteres, pulando textos entre aspas e parênteses. Para sobre o caractere. */
    private function until(string $stop): string
    {
        $start = $this->i;
        $depth = 0;
        while ($this->i < $this->len) {
            $c = $this->css[$this->i];
            if ($c === '"' || $c === "'") {
                $end = $this->i + 1;
                while ($end < $this->len && $this->css[$end] !== $c) {
                    $end += $this->css[$end] === '\\' ? 2 : 1;
                }
                if ($end >= $this->len) {
                    $this->fail('a text in quotes was not closed');
                }
                $this->i = $end + 1;
                continue;
            }
            if ($c === '\\') {
                $this->i += 2;
                continue;
            }
            if ($c === '(') {
                ++$depth;
            } elseif ($c === ')') {
                --$depth;
            } elseif ($depth <= 0 && str_contains($stop, $c)) {
                break;
            }
            ++$this->i;
        }

        return substr($this->css, $start, $this->i - $start);
    }
}
