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
     * O que component.json pede além do normal.
     *
     * @return list<array<string, mixed>>
     */
    public static function capabilities(mixed $given): array
    {
        return $given === null || (is_array($given) && array_is_list($given) && array_diff(array_map(Data::toStr(...), $given), [CssScope::FIXED]) === [])
            ? []
            : [['field' => 'capabilities', 'problem' => 'use a list with: ' . CssScope::FIXED]];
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
