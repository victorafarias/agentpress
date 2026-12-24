<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Grava componentes e modelos do site, depois de conferir template, CSS, esquema e exemplo. */
final readonly class DesignEditor
{
    public function __construct(
        private ObjectStore $store,
        private Changesets $changesets,
        private Components $components,
        private ComponentCheck $check,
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
            if (preg_match('#^site/[a-z][a-z0-9-]{1,40}$#D', $handle) !== 1) {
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
            $problems = $this->check->schema($payload['schema']);
            if ($payload['schema']['type'] !== 'object') {
                $problems[] = ['field' => 'schema.type', 'problem' => 'must be "object": props are always an object'];
            }
            $payload['schema'] += ['additionalProperties' => false];
            if ($problems === []) {
                array_push($problems, ...$this->check->example($payload['example'], $payload['schema']));
            }
            array_push($problems, ...$this->check->code($payload['template'], $payload['css'], Components::id($handle)));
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
            $problems = $this->check->code($payload['template'], $payload['css'], 't-' . Components::id($name));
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

    /** @param list<array<string, mixed>> $problems */
    private function refuse(array $problems, string $code): void
    {
        if ($problems !== []) {
            throw new ToolError($code, ['n' => count($problems)], ['problems' => array_slice($problems, 0, 10)]);
        }
    }
}
