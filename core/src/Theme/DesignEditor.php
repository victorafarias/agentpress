<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\Validator;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/** Grava componentes e modelos do site, depois de conferir template, CSS, esquema e exemplo. */
final readonly class DesignEditor
{
    private const KINDS = ['richtext', 'html', 'link', 'media', 'handle'];
    private const TYPES = ['string', 'number', 'integer', 'boolean', 'array', 'object'];
    /**
     * Aviso cedo, com explicação. A barreira de verdade é a política de conteúdo da página,
     * que não executa script embutido nem de fora.
     */
    private const FORBIDDEN = [
        '/<\s*script\b/i' => 'script tags do not run on the site. Interactive behavior needs a plugin',
        '/<\s*(iframe|object|embed|base|meta|link|style|frame|frameset|applet|portal)\b/i' => 'this tag is not allowed. Put CSS in "css"; for videos and maps use embed() and map()',
        '/[\s"\'\/]on[a-z]+\s*=/i' => 'event attributes (onclick and similar) do not run on the site',
        '/[\s"\'\/]style\s*=/i' => 'style attributes are blocked on the site. Use a class and "css"',
        '/javascript\s*:/i' => 'javascript: addresses are not allowed',
        '/[\s"\']srcdoc\s*=/i' => 'srcdoc is not allowed',
    ];

    public function __construct(
        private ObjectStore $store,
        private Changesets $changesets,
        private Components $components,
        private Sandbox $sandbox,
        private Renderer $renderer,
        private Templates $templates,
        private Db $db,
    ) {
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array{Revision, string} versão e HTML do exemplo
     */
    public function saveComponent(Changeset $c, array $in): array
    {
        return $this->store->with($c->id, function () use ($c, $in): array {
            $handle = Data::str($in, 'handle');
            if (preg_match('#^site/[a-z][a-z0-9-]{1,40}$#', $handle) !== 1) {
                throw new ToolError('invalid_component_handle', ['handle' => $handle]);
            }
            $before = $this->store->get('component', $handle);
            $payload = [
                'label' => Text::clean(Data::str($in, 'label', Data::str($before ?? [], 'label', ucfirst(str_replace('-', ' ', substr($handle, 5))))), 80),
                'description' => Text::clean(Data::str($in, 'description', Data::str($before ?? [], 'description')), 400),
                'template' => Data::str($in, 'template', Data::str($before ?? [], 'template')),
                'css' => Data::str($in, 'css', Data::str($before ?? [], 'css')),
                'schema' => array_key_exists('schema', $in) ? Data::map($in, 'schema') : Data::map($before ?? [], 'schema'),
                'example' => array_key_exists('example', $in) ? Data::map($in, 'example') : Data::map($before ?? [], 'example'),
                'container' => Data::bool($in, 'container', Data::bool($before ?? [], 'container')),
            ];
            $payload['schema'] += ['type' => 'object'];
            $problems = $this->schema($payload['schema'], 'schema', 1);
            if ($payload['schema']['type'] !== 'object') {
                $problems[] = ['field' => 'schema.type', 'problem' => 'must be "object": props are always an object'];
            }
            $payload['schema'] += ['additionalProperties' => false];
            if ($problems === []) {
                foreach (Validator::errors($payload['example'], $payload['schema']) as $e) {
                    $problems[] = ['field' => 'example' . ($e['field'] === '' ? '' : '.' . $e['field']), 'problem' => $e['problem']];
                }
            }
            array_push($problems, ...$this->code($payload['template'], $payload['css'], Components::id($handle)));
            if (trim($payload['template']) === '') {
                $problems[] = ['field' => 'template', 'problem' => 'required'];
            }
            $this->refuse($problems, 'invalid_component');
            $r = $this->changesets->stage($c, $this->store->ensure('component', $handle), $payload);
            // Só depois de gravado no pacote o componente existe para o montador, já com as regras do exemplo.
            $this->components->forget();
            $this->renderer->begin(new PageState(null, null, true));
            try {
                $html = $this->renderer->preview($handle, $payload['example']);
            } catch (TemplateError $e) {
                $this->refuse([['field' => 'template', 'line' => $e->atLine, 'problem' => 'the example failed: ' . $e->getMessage()]], 'invalid_component');
                throw $e;
            }

            return [$r, $html];
        });
    }

    /** @param array<string, mixed> $in */
    public function saveTemplate(Changeset $c, array $in): string
    {
        return $this->store->with($c->id, function () use ($c, $in): string {
            $name = Data::str($in, 'name');
            if (!Templates::validName($name)) {
                throw new ToolError('invalid_template_name', ['name' => $name]);
            }
            $o = $this->store->ensure('template', $name);
            if (Data::bool($in, 'reset')) {
                $this->changesets->stage($c, $o, $this->store->get('template', $name) ?? ['template' => '', 'css' => ''], 'trash');

                return 'reset';
            }
            $before = $this->store->get('template', $name) ?? [];
            $payload = ['name' => $name, 'template' => Data::str($in, 'template', Data::str($before, 'template')), 'css' => Data::str($in, 'css', Data::str($before, 'css'))];
            $problems = $this->code($payload['template'], $payload['css'], 't-' . Components::id($name));
            if (!in_array($name, ['archive', 'search', 'not_found', 'gate'], true) && !str_starts_with($name, 'archive:') && preg_match('/\{\{-?\s*content\(\)/', $payload['template']) !== 1) {
                $problems[] = ['field' => 'template', 'problem' => $name === 'layout' ? 'the layout must have {{ content() }}: that is where the page goes' : 'the template must have {{ content() }}: that is where the blocks go'];
            }
            $this->refuse($problems, 'invalid_template');
            $this->changesets->stage($c, $o, $payload);

            return 'saved';
        });
    }

    /** O modelo em vigor: o do site ou o do tema base, para servir de ponto de partida. */
    public function template(string $name): ?string
    {
        $t = $this->store->get('template', $name);
        $base = match (true) {
            str_starts_with($name, 'archive:') => 'archive',
            str_starts_with($name, 'entry:'), str_starts_with($name, 'custom-') => 'entry',
            default => $name,
        };

        return $t === null ? $this->templates->base($base) : Data::str($t, 'template');
    }

    /**
     * Entradas publicadas que usam o componente.
     *
     * @return list<array{public_id: string, title: string, path: string}>
     */
    public function usedIn(string $handle, int $limit = 50): array
    {
        $out = [];
        // MySQL grava o JSON com espaço depois dos dois-pontos; MariaDB guarda como chegou.
        foreach ($this->db->rows(
            "SELECT o.public_id, e.title, e.path FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.status = 'published' AND (r.payload LIKE ? OR r.payload LIKE ?) ORDER BY e.title LIMIT $limit",
            ['%"component": "' . addcslashes($handle, '%_\\') . '"%', '%"component":"' . addcslashes(str_replace('/', '\/', $handle), '%_') . '"%'],
        ) as $r) {
            $out[] = ['public_id' => Data::str($r, 'public_id'), 'title' => Data::str($r, 'title'), 'path' => Data::str($r, 'path')];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function code(string $template, string $css, string $id): array
    {
        $out = [];
        foreach (self::FORBIDDEN as $rx => $why) {
            if (preg_match($rx, $template, $m, PREG_OFFSET_CAPTURE) === 1) {
                $out[] = ['field' => 'template', 'line' => substr_count(substr($template, 0, $m[0][1]), "\n") + 1, 'problem' => $why];
            }
        }
        try {
            $this->sandbox->check(CssScope::stamp($template, $id));
        } catch (TemplateError $e) {
            $out[] = ['field' => 'template', 'line' => $e->atLine, 'problem' => $e->getMessage()];
        }
        try {
            CssScope::compile($css, $id);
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
    private function schema(array $s, string $at, int $depth): array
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
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) !== 1) {
                $out[] = ['field' => "$at.properties.$name", 'problem' => 'field names use lowercase letters, numbers and _'];
            }
            array_push($out, ...$this->schema(Data::toMap($p), "$at.properties.$name", $depth + 1));
        }
        if (is_array($s['items'] ?? null)) {
            array_push($out, ...$this->schema(Data::map($s, 'items'), "$at.items", $depth + 1));
        }

        return array_slice($out, 0, 10);
    }

    /** @param list<array<string, mixed>> $problems */
    private function refuse(array $problems, string $code): void
    {
        if ($problems !== []) {
            throw new ToolError($code, ['n' => count($problems)], ['problems' => array_slice($problems, 0, 10)]);
        }
    }
}
