<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Tipos de conteúdo: os do núcleo (page e post) e os criados pelo agente. */
final readonly class Types
{
    public const FIELD_TYPES = ['text', 'long_text', 'rich_text', 'number', 'boolean', 'date', 'datetime', 'image', 'url', 'select', 'relation'];
    private const FILTERABLE = ['text', 'number', 'boolean', 'date', 'datetime', 'select', 'relation'];
    private const MULTIPLE = ['text', 'image', 'select', 'relation'];
    private const RESERVED = ['title', 'path', 'type', 'status', 'published_at', 'updated_at', 'id'];

    public function __construct(private ObjectStore $store, private Settings $settings, private Translator $t)
    {
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return array_replace($this->core(), $this->store->all('content_type'));
    }

    /** @return array<string, mixed> */
    public function get(string $handle): array
    {
        return $this->find($handle) ?? throw new ToolError('type_not_found', ['type' => $handle], ['available' => array_keys($this->all())]);
    }

    /** @return array<string, mixed>|null */
    public function find(string $handle): ?array
    {
        return $this->all()[$handle] ?? null;
    }

    public function isCore(string $handle): bool
    {
        return isset($this->core()[$handle]);
    }

    /** @return array<string, array<string, mixed>> */
    private function core(): array
    {
        $l = $this->settings->str('site.locale');
        $t = fn (string $k): string => $this->t->t($k, [], $l);

        return [
            'page' => [
                'handle' => 'page', 'label' => $t('type.page'), 'label_plural' => $t('type.pages'), 'description' => '', 'path_prefix' => '', 'archive' => false, 'archive_path' => '',
                'schema_org' => 'WebPage', 'taxonomies' => [], 'sort' => ['by' => 'title', 'direction' => 'asc'], 'fields' => [],
            ],
            'post' => [
                'handle' => 'post', 'label' => $t('type.post'), 'label_plural' => $t('type.posts'), 'description' => '', 'path_prefix' => '/blog', 'archive' => true, 'archive_path' => '/blog',
                'schema_org' => 'BlogPosting', 'sort' => ['by' => 'published_at', 'direction' => 'desc'],
                'taxonomies' => [['handle' => 'category', 'label' => $t('type.categories')], ['handle' => 'tag', 'label' => $t('type.tags')]],
                'fields' => [
                    ['name' => 'summary', 'type' => 'long_text', 'label' => $t('type.summary'), 'required' => false, 'filterable' => false, 'multiple' => false],
                    ['name' => 'cover', 'type' => 'image', 'label' => $t('type.cover'), 'required' => false, 'filterable' => false, 'multiple' => false],
                ],
            ],
        ];
    }

    /**
     * Completa e confere a definição enviada pelo agente.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed>|null $before
     *
     * @return array<string, mixed>
     */
    public function normalize(array $in, ?array $before): array
    {
        $problems = [];
        $handle = Data::str($in, 'handle');
        if (preg_match('/^[a-z][a-z0-9_]{1,39}$/D', $handle) !== 1) {
            $problems[] = ['field' => 'handle', 'problem' => 'use lowercase letters, numbers and underscore, starting with a letter (2 to 40 characters)'];
        }
        $in += $before ?? [];
        $label = Text::clean(Data::str($in, 'label', ucfirst($handle)), 80);
        $slug = Text::slug(Data::str($in, 'label_plural', $label));
        $prefix = array_key_exists('path_prefix', $in) ? Data::str($in, 'path_prefix') : '/' . $slug;
        $prefix = in_array(trim($prefix), ['', '/'], true) ? '' : Text::path($prefix);
        if ($prefix !== '' && !Text::validPath($prefix)) {
            $problems[] = ['field' => 'path_prefix', 'problem' => 'use a path such as /rooms'];
        }
        $archive = Data::bool($in, 'archive', $handle !== 'page');
        $archivePath = Text::path(Data::str($in, 'archive_path', $prefix === '' ? '/' . $slug : $prefix));
        if ($archive && ($archivePath === '/' || !Text::validPath($archivePath))) {
            $problems[] = ['field' => 'archive_path', 'problem' => 'use a path such as /rooms, different from the home page'];
        }
        if ($archive) {
            foreach ($this->all() as $h => $other) {
                if ($h !== $handle && ($other['archive'] ?? false) === true && Data::str($other, 'archive_path') === $archivePath) {
                    $problems[] = ['field' => 'archive_path', 'problem' => "already used by the type \"$h\""];
                }
            }
        }
        $fields = [];
        $names = [];
        foreach (Data::maps($in, 'fields') as $i => $f) {
            [$field, $bad] = $this->field($f, $i);
            $problems = [...$problems, ...$bad];
            $name = Data::str($field, 'name');
            if (isset($names[$name])) {
                $problems[] = ['field' => "fields.$i.name", 'problem' => "\"$name\" appears twice"];
            }
            $names[$name] = true;
            $fields[] = $field;
        }
        $tax = [];
        foreach (Data::list($in, 'taxonomies') as $i => $x) {
            $x = is_string($x) ? ['handle' => $x] : Data::toMap($x);
            $h = Data::str($x, 'handle');
            if (preg_match('/^[a-z][a-z0-9_]{1,39}$/D', $h) !== 1) {
                $problems[] = ['field' => "taxonomies.$i.handle", 'problem' => 'use lowercase letters, numbers and underscore'];
            }
            $tax[] = ['handle' => $h, 'label' => Text::clean(Data::str($x, 'label', ucfirst($h)), 80)];
        }
        $sort = Data::map($in, 'sort');
        $by = Data::str($sort, 'by', 'title');
        if (!in_array($by, ['title', 'published_at', 'updated_at'], true) && !in_array($by, array_map(static fn (array $f): string => Data::str($f, 'name'), array_filter($fields, static fn (array $f): bool => ($f['filterable'] ?? false) === true)), true)) {
            $problems[] = ['field' => 'sort.by', 'problem' => 'use title, published_at, updated_at or a filterable field'];
        }
        if ($problems !== []) {
            throw new ToolError('invalid_type', ['type' => $handle], ['problems' => array_slice($problems, 0, 12)]);
        }

        return [
            'handle' => $handle, 'label' => $label, 'label_plural' => Text::clean(Data::str($in, 'label_plural', $label), 80), 'description' => Text::clean(Data::str($in, 'description'), 500),
            'path_prefix' => $prefix, 'archive' => $archive, 'archive_path' => $archive ? $archivePath : '', 'schema_org' => Text::clean(Data::str($in, 'schema_org'), 40),
            'taxonomies' => $tax, 'sort' => ['by' => $by, 'direction' => Data::str($sort, 'direction') === 'desc' ? 'desc' : 'asc'], 'fields' => $fields,
        ];
    }

    /**
     * @param array<string, mixed> $f
     *
     * @return array{array<string, mixed>, list<array{field: string, problem: string}>}
     */
    private function field(array $f, int $i): array
    {
        $bad = [];
        $name = Data::str($f, 'name');
        $type = Data::str($f, 'type');
        if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name) !== 1 || in_array($name, self::RESERVED, true)) {
            $bad[] = ['field' => "fields.$i.name", 'problem' => 'use lowercase letters, numbers and underscore; ' . implode(', ', self::RESERVED) . ' are reserved'];
        }
        if (!in_array($type, self::FIELD_TYPES, true)) {
            $bad[] = ['field' => "fields.$i.type", 'problem' => 'use one of: ' . implode(', ', self::FIELD_TYPES)];
        }
        $filterable = Data::bool($f, 'filterable');
        if ($filterable && !in_array($type, self::FILTERABLE, true)) {
            $bad[] = ['field' => "fields.$i.filterable", 'problem' => "a $type field cannot be filtered"];
        }
        $multiple = Data::bool($f, 'multiple');
        if ($multiple && !in_array($type, self::MULTIPLE, true)) {
            $bad[] = ['field' => "fields.$i.multiple", 'problem' => "a $type field holds one value"];
        }
        $out = ['name' => $name, 'type' => $type, 'label' => Text::clean(Data::str($f, 'label', ucfirst(str_replace('_', ' ', $name))), 80), 'required' => Data::bool($f, 'required'), 'filterable' => $filterable, 'multiple' => $multiple];
        if (Data::str($f, 'help') !== '') {
            $out['help'] = Text::clean(Data::str($f, 'help'), 300);
        }
        if ($type === 'select') {
            $options = array_values(array_filter(array_map(static fn (mixed $o): string => Text::clean(is_array($o) ? Data::str($o, 'value') : Data::toStr($o), 120), Data::list($f, 'options')), static fn (string $o): bool => $o !== ''));
            if ($options === []) {
                $bad[] = ['field' => "fields.$i.options", 'problem' => 'a select field needs its list of options'];
            }
            $out['options'] = $options;
        }
        if ($type === 'relation') {
            $to = Data::str($f, 'to');
            if ($to === '') {
                $bad[] = ['field' => "fields.$i.to", 'problem' => 'say which content type this field points to'];
            }
            $out['to'] = $to;
        }
        if ($type === 'number') {
            $out['unit'] = Text::clean(Data::str($f, 'unit'), 20);
            $out['decimals'] = max(0, min(6, Data::int($f, 'decimals')));
            foreach (['min', 'max'] as $k) {
                if (is_numeric($f[$k] ?? null)) {
                    $out[$k] = $f[$k] + 0;
                }
            }
        }

        return [$out, $bad];
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array<string, array<string, mixed>> nome => definição
     */
    public static function fields(array $type): array
    {
        $out = [];
        foreach (Data::maps($type, 'fields') as $f) {
            $out[Data::str($f, 'name')] = $f;
        }

        return $out;
    }

    /** @return array<string, string> todas as classificações em uso: nome => rótulo */
    public function taxonomies(): array
    {
        $out = [];
        foreach ($this->all() as $t) {
            foreach (Data::maps($t, 'taxonomies') as $x) {
                $out[Data::str($x, 'handle')] = Data::str($x, 'label');
            }
        }

        return $out;
    }
}
