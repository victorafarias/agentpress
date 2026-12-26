<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\Validator;
use AgentPress\Media\MediaLibrary;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Components;
use AgentPress\Theme\Icons;
use AgentPress\Theme\Themes;

/**
 * Árvore de blocos de uma entrada: { id, component, props, style?, children? }.
 * Toda operação confere a árvore inteira; se algo falhar, nada muda e o erro aponta bloco e campo.
 */
final readonly class Blocks
{
    private const MAX_BLOCKS = 300;
    private const MAX_DEPTH = 4;
    /** Um só por página: dois brigariam pelo mesmo lugar da tela, ou pelo destino. */
    private const ONCE = ['top_bar' => 'position "top_bar"', 'floating' => 'position "floating"', 'core/redirect' => 'core/redirect'];

    public function __construct(private Components $components, private HtmlCleaner $html, private MediaLibrary $media, private ObjectStore $store)
    {
    }

    /**
     * @param list<mixed> $tree
     *
     * @return list<array<string, mixed>>
     */
    public function normalize(array $tree): array
    {
        $problems = [];
        $ids = [];
        $out = $this->level($tree, 1, '', $ids, $problems);
        foreach (array_count_values(self::single($out)) as $what => $n) {
            if ($n > 1) {
                $problems[] = ['problem' => 'only one block of the page can use ' . self::ONCE[$what]];
            }
        }
        if (count($ids) > self::MAX_BLOCKS) {
            $problems[] = ['problem' => 'a page holds up to ' . self::MAX_BLOCKS . ' blocks'];
        }
        if ($problems !== []) {
            throw new ToolError('invalid_blocks', ['n' => count($problems)], ['problems' => array_slice($problems, 0, 10)]);
        }

        return $out;
    }

    /**
     * @param list<mixed> $tree
     * @param array<string, true> $ids
     * @param list<array<string, mixed>> $problems
     *
     * @return list<array<string, mixed>>
     */
    private function level(array $tree, int $depth, string $where, array &$ids, array &$problems, string $inside = ''): array
    {
        $out = [];
        $colors = null;
        foreach ($tree as $i => $b) {
            $b = Data::toMap($b);
            $at = $where . '[' . $i . ']';
            $handle = Data::str($b, 'component');
            $id = Data::str($b, 'id');
            $name = $id !== '' ? $id : $at;
            $def = $this->components->find($handle);
            if ($def === null) {
                $problems[] = ['block' => $name, 'component' => $handle, 'problem' => $handle === '' ? 'each block needs "component"' : 'unknown component. Use component_list'];
                continue;
            }
            foreach (array_diff(array_keys($b), ['id', 'component', 'props', 'style', 'children']) as $extra) {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => $extra, 'problem' => 'unknown key. Component fields go inside "props"'];
            }
            if ($id !== '' && preg_match('/^[a-z][a-z0-9_-]{0,39}$/D', $id) !== 1) {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'id', 'problem' => 'use lowercase letters, numbers and hyphen, starting with a letter'];
            }
            while ($id === '' || isset($ids[$id])) {
                if ($id !== '') {
                    $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'id', 'problem' => 'this id appears twice on the page'];
                }
                $id = 'b' . substr(bin2hex(random_bytes(4)), 0, 6);
            }
            $ids[$id] = true;
            $schema = Data::map($def, 'schema');
            $props = Data::map($b, 'props');
            foreach (Validator::errors($props, $schema) as $e) {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'props' . ($e['field'] === '' ? '' : '.' . $e['field']), 'problem' => $e['problem']] + ($e['field'] === '' ? ['accepted' => array_keys(Data::map($schema, 'properties'))] : []);
            }
            $props = Data::toMap($this->values($props, $schema, 'props', $name, $handle, $problems));
            $block = ['id' => $id, 'component' => $handle, 'props' => $props];
            $style = BlockStyle::read(Data::map($b, 'style'), $colors ??= Data::map(Themes::of($this->store), 'color'), static function (string $field, string $why) use (&$problems, $name, $handle): void {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'style.' . $field, 'problem' => $why];
            });
            $position = $style['position'] ?? '';
            if ($depth > 1 && in_array($position, ['top_bar', 'floating'], true)) {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'style.position', 'problem' => $position . ' is only for a block at the top level of the page, not inside another'];
            } elseif ($position === 'sticky' && !in_array($inside, ['core/layout', 'core/columns'], true)) {
                // Solto na página, o conteúdo seguinte passaria por baixo dele sem ninguém ver.
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'style.position', 'problem' => 'sticky is only for a direct child of core/layout or core/columns, where it has a column of its own. For a bar at the top of the page use top_bar'];
            }
            if ($style !== []) {
                $block['style'] = $style;
            }
            $children = Data::list($b, 'children');
            if (($def['container'] ?? false) === true) {
                if ($depth >= self::MAX_DEPTH && $children !== []) {
                    $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'children', 'problem' => 'blocks nest up to ' . self::MAX_DEPTH . ' levels'];
                } else {
                    $block['children'] = $this->level($children, $depth + 1, $at . '.children', $ids, $problems, $handle);
                }
            } elseif ($children !== []) {
                $problems[] = ['block' => $name, 'component' => $handle, 'field' => 'children', 'problem' => 'this component does not hold other blocks. Use core/group, core/columns or core/layout'];
            }
            $out[] = $block;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $tree
     *
     * @return list<string> o que cada página só pode ter uma vez
     */
    private static function single(array $tree): array
    {
        $out = [];
        foreach ($tree as $b) {
            foreach ([Data::str($b, 'style.position'), Data::str($b, 'component')] as $what) {
                if (isset(self::ONCE[$what])) {
                    $out[] = $what;
                }
            }
            array_push($out, ...self::single(Data::maps($b, 'children')));
        }

        return $out;
    }

    /**
     * Aplica o significado de cada campo ("kind"): limpa HTML, confere links e imagens.
     *
     * @param array<string, mixed> $schema
     * @param list<array<string, mixed>> $problems
     */
    private function values(mixed $v, array $schema, string $path, string $block, string $component, array &$problems): mixed
    {
        $bad = static function (string $why) use (&$problems, $path, $block, $component): void {
            $problems[] = ['block' => $block, 'component' => $component, 'field' => $path, 'problem' => $why];
        };
        if (is_array($v)) {
            $items = Data::map($schema, 'items');
            $props = Data::map($schema, 'properties');
            foreach ($v as $k => $sub) {
                $v[$k] = $this->values($sub, is_int($k) ? $items : Data::map($props, (string) $k), $path . '.' . $k, $block, $component, $problems);
            }

            return $v;
        }
        if (!is_string($v)) {
            return $v;
        }
        switch (Data::str($schema, 'kind')) {
            case 'richtext':
                return $this->html->clean($v);
            case 'html':
                return $this->html->free($v);
            case 'link':
                if ($v !== '' && !HtmlCleaner::safeLink($v)) {
                    $bad('use an address starting with https://, /, #, mailto: or tel:');
                }

                return trim($v);
            case 'media':
                if ($v !== '' && !$this->media->exists($v)) {
                    $bad('no image with this id. Use media_search or media_upload');
                }

                return $v;
            case 'icon':
                if ($v !== '' && !Icons::exists($this->store, $v)) {
                    $bad('no icon with this name. Use one of: ' . implode(', ', array_slice(Icons::names($this->store), 0, 60)) . '. Add others with icon_save');
                }

                return $v;
            default:
                return $v;
        }
    }

    /**
     * Operações pontuais. Ou todas valem, ou nenhuma.
     *
     * @param list<array<string, mixed>> $tree
     * @param list<array<string, mixed>> $ops
     *
     * @return list<array<string, mixed>>
     */
    public function patch(array $tree, array $ops): array
    {
        foreach ($ops as $i => $op) {
            try {
                $tree = $this->operation($tree, $op);
            } catch (\DomainException $e) {
                throw new ToolError('invalid_operation', ['n' => $i + 1], ['operation' => $i, 'op' => Data::str($op, 'op'), 'block' => Data::str($op, 'block', Data::str($op, 'after', Data::str($op, 'before'))), 'problem' => $e->getMessage(), 'block_ids' => array_slice(self::ids($tree), 0, 60)]);
            }
        }

        return $this->normalize($tree);
    }

    /**
     * @param list<array<string, mixed>> $tree
     * @param array<string, mixed> $op
     *
     * @return list<array<string, mixed>>
     */
    private function operation(array $tree, array $op): array
    {
        $kind = Data::str($op, 'op');
        $id = Data::str($op, 'block');
        if (is_array($op['block'] ?? null)) {
            $id = '';
        }
        switch ($kind) {
            case 'set':
            case 'unset':
                $path = Data::str($op, 'path');
                if (preg_match('/^(props|style)\./', $path) !== 1 && $path !== 'style' && !($kind === 'set' && $path === 'props')) {
                    throw new \DomainException('path must start with "props." or "style.", for example props.title');
                }
                if ($kind === 'set' && !array_key_exists('value', $op)) {
                    throw new \DomainException('"value" is missing');
                }

                return $this->change($tree, $id, static function (array $b) use ($path, $op, $kind): array {
                    $keys = explode('.', $path);
                    $root = ['b' => $b];
                    $ref = &$root['b'];
                    $last = array_pop($keys);
                    foreach ($keys as $k) {
                        if (!is_array($ref)) {
                            throw new \DomainException("\"$path\" does not exist in this block");
                        }
                        if (!array_key_exists($k, $ref)) {
                            $ref[$k] = [];
                        }
                        $ref = &$ref[$k];
                    }
                    if (!is_array($ref)) {
                        throw new \DomainException("\"$path\" does not exist in this block");
                    }
                    if ($kind === 'set') {
                        if (array_is_list($ref) && $ref !== [] && (!ctype_digit($last) || (int) $last > count($ref))) {
                            throw new \DomainException("position \"$last\" is outside the list (it has " . count($ref) . ' items)');
                        }
                        $ref[$last] = $op['value'];
                    } elseif (array_key_exists($last, $ref)) {
                        $isList = array_is_list($ref);
                        unset($ref[$last]);
                        $ref = $isList ? array_values($ref) : $ref;
                    }

                    return Data::toMap($root['b']);
                });
            case 'replace':
                $new = Data::toMap($op['with'] ?? $op['value'] ?? null);
                if (Data::str($new, 'component') === '') {
                    throw new \DomainException('"with" must be a block: { component, props }');
                }

                return $this->change($tree, $id, static fn (array $b): array => ['id' => Data::str($new, 'id', Data::str($b, 'id'))] + $new);
            case 'remove':
                $found = null;
                $tree = self::take($tree, $id, $found);
                if ($found === null) {
                    throw new \DomainException("no block with id \"$id\"");
                }

                return $tree;
            case 'move':
                $found = null;
                $tree = self::take($tree, $id, $found);
                if ($found === null) {
                    throw new \DomainException("no block with id \"$id\"");
                }

                return self::put($tree, $found, $op);
            case 'insert':
                $new = Data::map($op, 'block');
                if (Data::str($new, 'component') === '') {
                    throw new \DomainException('"block" must be a block: { component, props }');
                }

                return self::put($tree, $new, $op);
            default:
                throw new \DomainException('unknown op. Use set, unset, replace, insert, move or remove');
        }
    }

    /**
     * @param list<array<string, mixed>> $tree
     * @param \Closure(array<string, mixed>): array<string, mixed> $fn
     *
     * @return list<array<string, mixed>>
     */
    private function change(array $tree, string $id, \Closure $fn): array
    {
        $hit = false;
        $walk = static function (array $level) use (&$walk, &$hit, $id, $fn): array {
            foreach ($level as $i => $b) {
                $b = Data::toMap($b);
                if (!$hit && Data::str($b, 'id') === $id) {
                    $hit = true;
                    $level[$i] = $fn($b);
                } elseif (isset($b['children'])) {
                    $b['children'] = $walk(Data::maps($b, 'children'));
                    $level[$i] = $b;
                }
            }

            return $level;
        };
        $tree = array_map(Data::toMap(...), array_values($walk($tree)));
        if (!$hit) {
            throw new \DomainException("no block with id \"$id\"");
        }

        return $tree;
    }

    /**
     * @param list<array<string, mixed>> $tree
     * @param array<string, mixed>|null $found
     *
     * @return list<array<string, mixed>>
     */
    private static function take(array $tree, string $id, ?array &$found): array
    {
        $out = [];
        foreach ($tree as $b) {
            if ($found === null && Data::str($b, 'id') === $id) {
                $found = $b;
                continue;
            }
            if (isset($b['children'])) {
                $b['children'] = self::take(Data::maps($b, 'children'), $id, $found);
            }
            $out[] = $b;
        }

        return $out;
    }

    /**
     * Coloca um bloco: "after", "before" ou "into" (dentro de um contêiner); sem posição, no fim.
     *
     * @param list<array<string, mixed>> $tree
     * @param array<string, mixed> $block
     * @param array<string, mixed> $op
     *
     * @return list<array<string, mixed>>
     */
    private static function put(array $tree, array $block, array $op): array
    {
        $into = Data::str($op, 'into');
        $ref = $into !== '' ? $into : Data::str($op, 'after', Data::str($op, 'before'));
        if ($ref === '') {
            return Data::str($op, 'at') === 'start' ? [$block, ...$tree] : [...$tree, $block];
        }
        $before = $into === '' && Data::str($op, 'after') === '';
        $hit = false;
        $walk = static function (array $level) use (&$walk, &$hit, $ref, $into, $before, $block, $op): array {
            $out = [];
            foreach ($level as $b) {
                $b = Data::toMap($b);
                $match = !$hit && Data::str($b, 'id') === $ref;
                if ($match) {
                    $hit = true;
                    if ($into !== '') {
                        $kids = Data::maps($b, 'children');
                        $b['children'] = Data::str($op, 'at') === 'start' ? [$block, ...$kids] : [...$kids, $block];
                        $out[] = $b;
                    } else {
                        array_push($out, ...($before ? [$block, $b] : [$b, $block]));
                    }
                    continue;
                }
                if (isset($b['children'])) {
                    $b['children'] = $walk(Data::maps($b, 'children'));
                }
                $out[] = $b;
            }

            return $out;
        };
        $tree = array_map(Data::toMap(...), $walk($tree));
        if (!$hit) {
            throw new \DomainException("no block with id \"$ref\"");
        }

        return $tree;
    }

    /**
     * @param list<array<string, mixed>> $tree
     *
     * @return list<string>
     */
    public static function ids(array $tree): array
    {
        $out = [];
        foreach ($tree as $b) {
            $out[] = Data::str($b, 'id');
            array_push($out, ...self::ids(Data::maps($b, 'children')));
        }

        return $out;
    }

    /**
     * Texto puro da árvore, para a busca.
     *
     * @param list<array<string, mixed>> $tree
     */
    public function text(array $tree): string
    {
        $out = [];
        foreach ($tree as $b) {
            $def = $this->components->find(Data::str($b, 'component'));
            $out[] = self::strings(Data::map($b, 'props'), Data::map($def ?? [], 'schema'));
            $out[] = $this->text(Data::maps($b, 'children'));
        }

        return trim((string) preg_replace('/\s*\n\s*/', "\n", implode("\n", $out)));
    }

    /** @param array<string, mixed> $schema */
    private static function strings(mixed $v, array $schema): string
    {
        if (is_array($v)) {
            $out = [];
            foreach ($v as $k => $sub) {
                $out[] = self::strings($sub, is_int($k) ? Data::map($schema, 'items') : Data::map(Data::map($schema, 'properties'), (string) $k));
            }

            return implode("\n", $out);
        }

        // Identificadores, links e opções fixas não são texto para leitura.
        return !is_string($v) || in_array(Data::str($schema, 'kind'), ['media', 'link', 'handle'], true) || isset($schema['enum'])
            ? '' : trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>', '</h2>', '</h3>', '</td>'], ' ', $v))));
    }

    /**
     * Componentes usados, para saber o que depende de quê.
     *
     * @param list<array<string, mixed>> $tree
     *
     * @return list<string>
     */
    public static function components(array $tree): array
    {
        $out = [];
        foreach ($tree as $b) {
            $out[] = Data::str($b, 'component');
            array_push($out, ...self::components(Data::maps($b, 'children')));
        }

        return array_values(array_unique($out));
    }
}
