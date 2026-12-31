<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Site\HtmlCleaner;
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
        $public = $this->publicPage($in, $before, $problems);
        $in += $before ?? [];
        $label = Text::clean(Data::str($in, 'label', ucfirst($handle)), 80);
        $slug = Text::slug(Data::str($in, 'label_plural', $label));
        $prefix = array_key_exists('path_prefix', $in) ? Data::str($in, 'path_prefix') : '/' . $slug;
        $prefix = in_array(trim($prefix), ['', '/'], true) ? '' : Text::path($prefix);
        if ($prefix !== '' && !Text::validPath($prefix)) {
            $problems[] = ['field' => 'path_prefix', 'problem' => 'use a path such as /rooms'];
        }
        // A listagem só levaria a endereços que não respondem: sem página nos itens, ela também não existe, e o endereço fica livre para uma página.
        $archive = $public && Data::bool($in, 'archive', $handle !== 'page');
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
        $to = $public ? '' : $this->redirectTo($in, $problems);
        if ($problems !== []) {
            throw new ToolError('invalid_type', ['type' => $handle], ['problems' => array_slice($problems, 0, 12)]);
        }

        return [
            'handle' => $handle, 'label' => $label, 'label_plural' => Text::clean(Data::str($in, 'label_plural', $label), 80), 'description' => Text::clean(Data::str($in, 'description'), 500),
            'path_prefix' => $prefix, 'archive' => $archive, 'archive_path' => $archive ? $archivePath : '', 'schema_org' => Text::clean(Data::str($in, 'schema_org'), 40),
            'taxonomies' => $tax, 'sort' => ['by' => $by, 'direction' => Data::str($sort, 'direction') === 'desc' ? 'desc' : 'asc'], 'fields' => $fields,
        ] + ($public ? [] : ['public_page' => false] + ($to === '' ? [] : ['redirect_to' => $to]));
    }

    /**
     * Confere a troca entre itens com página e sem página, e tira de $before o que não vale mais.
     *
     * @param array<string, mixed> $in
     * @param array<string, mixed>|null $before
     * @param list<array{field: string, problem: string}> $problems
     */
    private function publicPage(array $in, ?array &$before, array &$problems): bool
    {
        $was = self::hasPage($before ?? []);
        $public = Data::bool($in, 'public_page', $was);
        if ($public && !$was) {
            // A listagem saiu junto com as páginas: volta com o endereço de costume, e não desligada.
            unset($before['archive'], $before['archive_path']);
        }
        if ($public && Data::str($in, 'redirect_to') !== '') {
            $problems[] = ['field' => 'redirect_to', 'problem' => 'only used with public_page false: these items have a page of their own'];
        }
        if (!$public && Data::str($in, 'handle') === 'page') {
            $problems[] = ['field' => 'public_page', 'problem' => 'the type "page" always has pages. Create another type for internal data'];
        }
        if (!$public && Data::bool($in, 'archive')) {
            $problems[] = ['field' => 'archive', 'problem' => 'items without a page have no list page. Leave archive out and list them with entries() in a component or template'];
        }

        return $public;
    }

    /**
     * @param array<string, mixed> $in
     * @param list<array{field: string, problem: string}> $problems
     */
    private function redirectTo(array $in, array &$problems): string
    {
        $to = trim(Data::str($in, 'redirect_to'));
        if (str_starts_with($to, '/') && !str_starts_with($to, '//')) {
            $end = strcspn($to, '?#');
            $path = Text::path(substr($to, 0, $end));
            $to = $path . substr($to, $end);
            $ok = Text::validPath($path) && HtmlCleaner::safeLink($to);
        } else {
            $ok = $to === '' || (preg_match('#^https?://#i', $to) === 1 && filter_var($to, FILTER_VALIDATE_URL) !== false);
        }
        if (!$ok || strlen($to) > 2000) {
            $problems[] = ['field' => 'redirect_to', 'problem' => 'use a path of this site such as /plans, or a full https:// address'];
        }

        return $to;
    }

    /**
     * Os itens deste tipo têm página própria? Só o contrário fica gravado, e um tipo antigo continua como era.
     *
     * @param array<string, mixed> $type
     */
    public static function hasPage(array $type): bool
    {
        return ($type['public_page'] ?? true) !== false;
    }

    /** @return list<string> os tipos cujos itens não têm página */
    public function pageless(): array
    {
        return array_keys(array_filter($this->all(), static fn (array $t): bool => !self::hasPage($t)));
    }

    /**
     * Os valores que o site pode mostrar sozinho. Um campo interno continua em entry.fields, para o modelo que o pedir pelo nome.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    public static function shown(array $values, array $type): array
    {
        return array_diff_key($values, array_filter(self::fields($type), static fn (array $f): bool => ($f['show_on_page'] ?? true) === false));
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
        if (!Data::bool($f, 'show_on_page', true)) {
            $out['show_on_page'] = false;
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
