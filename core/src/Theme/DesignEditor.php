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
use AgentPress\Support\TextEdits;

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
            $asks = Data::strings(array_key_exists('capabilities', $in) ? $in : $before ?? [], 'capabilities');
            if ($asks !== []) {
                $payload['capabilities'] = $asks;
            }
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
            array_push($problems, ...ComponentCheck::capabilities($asks, $payload['template'], [SkipLink::CAPABILITY]));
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

    /**
     * Campos que uma pessoa preencheria sem nada mudar na página. Os do sistema são testados com ele.
     *
     * @param array<string, mixed> $component
     *
     * @return list<string>
     */
    public function unusedFields(string $handle, array $component): array
    {
        return Data::str($component, 'source') === 'core' ? [] : $this->check->unused(Data::str($component, 'template'), Data::map($component, 'schema'), explode('/', $handle, 2)[1] ?? '', Data::str($component, 'source') === 'plugin' ? $this->components->sources($handle) : []);
    }

    /** @return array<string, list<string>> por componente, dos que estão à disposição das páginas */
    public function allUnusedFields(): array
    {
        $out = [];
        foreach ($this->components->all() as $h => $c) {
            $out[$h] = $this->unusedFields($h, $c);
        }

        return array_filter($out);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return Revision|null a versão gravada, ou nada quando o modelo volta ao do tema base
     */
    public function saveTemplate(Changeset $c, array $in): ?Revision
    {
        return $this->store->with($c->id, function () use ($c, $in): ?Revision {
            $name = Data::str($in, 'name');
            if (!Templates::validName($name)) {
                throw new ToolError('invalid_template_name', ['name' => $name]);
            }
            $before = $this->store->get('template', $name);
            $base = Data::strOrNull($in, 'base_revision');
            $edits = Data::maps($in, 'css_edits');
            if ($edits !== []) {
                if (isset($in['css']) || Data::bool($in, 'reset')) {
                    throw new ToolError('invalid_template', [], ['problems' => [['field' => 'css_edits', 'problem' => 'send css_edits without css and without reset']]]);
                }
                $base ??= $before === null ? null : throw new ToolError('base_revision_needed', ['read' => 'template_save']);
            }
            $o = $this->store->ensure('template', $name);
            $read = $base === null ? null : $this->changesets->read($c, $o, $base);
            $in = TextEdits::apply(['css' => Data::str($before ?? [], 'css')], $edits, 'template_save') + $in;
            if (Data::bool($in, 'reset')) {
                $this->changesets->stage($c, $o, $before ?? ['template' => '', 'css' => ''], 'trash', $read);

                return null;
            }
            $payload = ['name' => $name, 'template' => Data::str($in, 'template', Data::str($before ?? [], 'template')), 'css' => Data::str($in, 'css', Data::str($before ?? [], 'css'))];
            $problems = $this->check->code($payload['template'], $payload['css'], 't-' . Components::id($name));
            if (!in_array($name, ['archive', 'search', 'not_found', 'gate'], true) && !str_starts_with($name, 'archive:') && preg_match('/\{\{-?\s*content\(\)/', $payload['template']) !== 1) {
                $problems[] = ['field' => 'template', 'problem' => $name === 'layout' ? 'the layout must have {{ content() }}: that is where the page goes' : 'the template must have {{ content() }}: that is where the blocks go'];
            }
            $this->refuse($problems, 'invalid_template');

            return $this->changesets->stage($c, $o, $payload, 'upsert', $read);
        });
    }

    /**
     * O modelo em vigor: o do site ou o do tema base, para servir de ponto de partida.
     *
     * @return array{template: string, css?: string, revision?: string}|null css e revisão só existem no modelo do site
     */
    public function template(string $name, ?Changeset $c = null): ?array
    {
        $r = $this->store->with($c?->id, function () use ($name): ?Revision {
            $o = $this->store->byHandle('template', $name);

            $r = $o === null ? null : $this->store->visible($o);

            // Uma volta ao tema base, ainda no pacote, também é uma versão.
            return $r?->operation === 'upsert' ? $r : null;
        });
        $base = match (true) {
            str_starts_with($name, 'archive:') => 'archive',
            str_starts_with($name, 'entry:'), str_starts_with($name, 'custom-') => 'entry',
            default => $name,
        };

        if ($r !== null) {
            return ['template' => Data::str($r->payload, 'template'), 'css' => Data::str($r->payload, 'css'), 'revision' => $r->publicId];
        }
        $t = $this->templates->base($base);

        return $t === null ? null : ['template' => $t];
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
