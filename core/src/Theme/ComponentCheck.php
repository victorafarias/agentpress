<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Mcp\Validator;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Confere template, CSS, campos e exemplo de um componente, venha ele do site ou de um plugin. */
final readonly class ComponentCheck
{
    private const KINDS = ['richtext', 'html', 'icon', 'link', 'media', 'handle'];
    private const TYPES = ['string', 'number', 'integer', 'boolean', 'array', 'object'];
    /**
     * Aviso cedo, com explicação. A barreira de verdade é a política de conteúdo da página,
     * que não executa script embutido nem de fora.
     */
    private const FORBIDDEN = [
        '/<\s*script\b/i' => 'script tags do not run on the site. Interactive behavior needs a plugin. Tracking and ads do not: see guide_read "tracking"',
        '/<\s*(iframe|object|embed|base|meta|link|style|frame|frameset|applet|portal)\b/i' => 'this tag is not allowed. Put CSS in "css"; for videos and maps use embed() and map()',
        '/[\s"\'\/]on[a-z]+\s*=/i' => 'event attributes (onclick and similar) do not run on the site',
        '/[\s"\'\/]style\s*=/i' => 'style attributes are blocked on the site. Use a class and "css"',
        '/javascript\s*:/i' => 'javascript: addresses are not allowed',
        '/[\s"\']srcdoc\s*=/i' => 'srcdoc is not allowed',
    ];

    public function __construct(private Sandbox $sandbox)
    {
    }

    /**
     * O que o componente pede além do normal.
     *
     * @param list<string> $known
     *
     * @return list<array<string, mixed>>
     */
    public static function capabilities(mixed $given, string $template, array $known = [CssScope::FIXED, SkipLink::CAPABILITY]): array
    {
        if ($given !== null && !(is_array($given) && array_is_list($given) && array_diff(array_map(Data::toStr(...), $given), $known) === [])) {
            return [['field' => 'capabilities', 'problem' => 'use a list with: ' . implode(', ', $known)]];
        }

        return SkipLink::declared(['capabilities' => $given]) && !SkipLink::leads($template) ? [['field' => 'capabilities', 'problem' => SkipLink::HOW]] : [];
    }

    /**
     * @param list<string> $capabilities
     *
     * @return list<array<string, mixed>>
     */
    public function code(string $template, string $css, string $id, array $capabilities = []): array
    {
        $out = [];
        foreach (self::FORBIDDEN as $rx => $why) {
            if (preg_match($rx, $template, $m, PREG_OFFSET_CAPTURE) === 1) {
                $out[] = ['field' => 'template', 'line' => substr_count(substr($template, 0, $m[0][1]), "\n") + 1, 'problem' => $why];
            }
        }
        try {
            // O limite vale para o que a pessoa escreveu, e não para as marcas que o sistema põe em cada elemento.
            Sandbox::size($template);
            $this->sandbox->compile(CssScope::stamp($template, $id));
        } catch (TemplateError $e) {
            $out[] = ['field' => 'template', 'line' => $e->atLine, 'problem' => $e->getMessage()];
        }
        try {
            CssScope::compile($css, $id, $capabilities);
        } catch (TemplateError $e) {
            $out[] = ['field' => 'css', 'line' => $e->atLine, 'problem' => $e->getMessage()];
        }

        return $out;
    }

    /**
     * Subconjunto de JSON Schema aceito nos campos: sem referências nem combinações, para o painel e o agente entenderem.
     *
     * @param array<string, mixed> $s
     *
     * @return list<array<string, mixed>>
     */
    public function schema(array $s, string $at = 'schema', int $depth = 1): array
    {
        $out = [];
        if ($depth > 5 || strlen(Json::encode($s)) > 20_000) {
            return [['field' => $at, 'problem' => 'schema too large or nested too deep']];
        }
        $known = ['type', 'kind', 'description', 'properties', 'required', 'items', 'enum', 'default', 'maxLength', 'minLength', 'minimum', 'maximum', 'minItems', 'maxItems', 'additionalProperties', 'pattern', 'title'];
        foreach (array_diff(array_keys($s), $known) as $k) {
            $out[] = ['field' => $at . '.' . $k, 'problem' => 'unknown keyword. Use: ' . implode(', ', $known)];
        }
        $type = Data::str($s, 'type');
        if (!in_array($type, self::TYPES, true)) {
            $out[] = ['field' => $at . '.type', 'problem' => 'use one of: ' . implode(', ', self::TYPES)];
        }
        $kind = Data::str($s, 'kind');
        if ($kind !== '' && ($type !== 'string' || !in_array($kind, self::KINDS, true))) {
            $out[] = ['field' => $at . '.kind', 'problem' => 'only for type string; use one of: ' . implode(', ', self::KINDS)];
        }
        if (is_string($s['pattern'] ?? null) && @preg_match('~' . str_replace('~', '\~', $s['pattern']) . '~u', '') === false) {
            $out[] = ['field' => $at . '.pattern', 'problem' => 'invalid regular expression'];
        }
        if ($type === 'array' && !is_array($s['items'] ?? null)) {
            $out[] = ['field' => $at . '.items', 'problem' => 'required for type array'];
        }
        foreach (Data::map($s, 'properties') as $name => $p) {
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name) !== 1) {
                $out[] = ['field' => "$at.properties.$name", 'problem' => 'field names use lowercase letters, numbers and _'];
            }
            array_push($out, ...$this->schema(Data::toMap($p), "$at.properties.$name", $depth + 1));
        }
        if (is_array($s['items'] ?? null)) {
            array_push($out, ...$this->schema(Data::map($s, 'items'), "$at.items", $depth + 1));
        }

        return array_slice($out, 0, 10);
    }

    /**
     * Uma pessoa consegue editar este campo no painel? Fica de fora o que é código ou nome interno, e o que não diz de que partes é feito.
     *
     * @param array<string, mixed> $s esquema do campo
     */
    public static function editable(array $s): bool
    {
        return match (Data::str($s, 'type')) {
            'object' => Data::str($s, 'kind') === 'param_map' || array_filter(Data::map($s, 'properties'), static fn (mixed $p): bool => self::editable(Data::toMap($p))) !== [],
            'array' => !in_array(Data::str($s, 'items.type'), ['array', 'boolean'], true) && self::editable(Data::map($s, 'items')),
            'string' => !in_array(Data::str($s, 'kind'), ['html', 'handle'], true),
            'number', 'integer', 'boolean' => true,
            default => false,
        };
    }

    /**
     * Campos que apareceriam no painel com o nome do código, por não terem "title".
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string> caminhos, como items.question
     */
    public static function untitled(array $schema, string $at = ''): array
    {
        $out = [];
        foreach (Data::map($schema, 'properties') as $name => $p) {
            $p = Data::toMap($p);
            if (!self::editable($p)) {
                continue;
            }
            if (trim(Data::str($p, 'title')) === '') {
                $out[] = $at . $name;
            }
            array_push($out, ...self::untitled(Data::str($p, 'type') === 'array' ? Data::map($p, 'items') : $p, $at . $name . '.'));
        }

        return $out;
    }

    /**
     * Campos que se preenchem e não mudam nada na página, porque nem o template nem o código do plugin os lê.
     *
     * @param array<string, mixed> $schema
     * @param array<string, string> $php arquivos do plugin, para um componente que recebe dados dele
     *
     * @return list<string> caminhos, como items.question
     */
    public function unused(string $template, array $schema, string $name = '', array $php = []): array
    {
        try {
            // A largura de um bloco é do sistema: quem a lê é o Renderer, em qualquer componente.
            $out = array_values(array_diff(FieldUse::unused($this->sandbox->tree($template), $schema), ['width']));
        } catch (TemplateError) {
            // O erro do template já tem o próprio aviso.
            return [];
        }
        if ($out === [] || $php === []) {
            return $out;
        }
        $code = implode("\n", $php);
        $props = self::handed($code, $name);
        if ($props === null || ($props !== '' && preg_match_all('/\$' . $props . '\b(?!\s*\[)/', $code) > 1)) {
            // Os campos chegam ao código por inteiro, e só ele sabe o que faz com cada um.
            return [];
        }

        return $props === '' ? $out : array_values(array_filter($out, static fn (string $f): bool => preg_match('/[\'"]' . preg_quote(substr((string) strrchr('.' . $f, '.'), 1), '/') . '[\'"]/', $code) !== 1));
    }

    /** O nome da variável que recebe os campos na função registrada com $r->component(). Vazio: nenhuma. Nulo: não dá para saber. */
    private static function handed(string $code, string $name): ?string
    {
        if (preg_match('/->\s*component\(\s*[\'"]' . preg_quote($name, '/') . '[\'"]\s*,\s*(.*)/s', $code, $m) !== 1) {
            return preg_match('/->\s*component\(\s*[^\'"\s]/', $code) === 1 ? null : '';
        }
        $params = preg_match('/^(?:static\s+)?(?:fn|function)\s*\(([^)]*)\)/', $m[1], $p) === 1 ? $p[1]
            : (preg_match('/^\[[^,\]]+,\s*[\'"](\w+)[\'"]\s*\]/', $m[1], $p) === 1 && preg_match('/function\s+' . $p[1] . '\s*\(([^)]*)\)/', $code, $p) === 1 ? $p[1] : null);
        if ($params === null) {
            return null;
        }

        // Quem recebe os campos é o parâmetro array, ou o que não diz o tipo.
        return preg_match('/(?:^|,)\s*(?:array\s+)?\$(\w+)/', $params, $p) === 1 ? $p[1] : '';
    }

    /**
     * O exemplo precisa obedecer aos campos declarados.
     *
     * @param array<string, mixed> $example
     * @param array<string, mixed> $schema
     *
     * @return list<array<string, mixed>>
     */
    public function example(array $example, array $schema): array
    {
        return array_map(static fn (array $e): array => ['field' => 'example' . ($e['field'] === '' ? '' : '.' . $e['field']), 'problem' => $e['problem']], Validator::errors($example, $schema));
    }
}
