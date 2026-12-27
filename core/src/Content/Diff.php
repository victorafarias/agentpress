<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/** O que mudou entre duas versões, em uma lista curta que serve ao agente e ao painel. */
final class Diff
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     *
     * @return list<array{field: string, change: string, before?: string, after?: string}>
     */
    public static function of(?array $before, ?array $after, int $max = 40): array
    {
        $out = [];
        if ($before === null || $after === null) {
            return $out;
        }
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $k) {
            $a = $before[$k] ?? null;
            $b = $after[$k] ?? null;
            if (Json::canonical($a) === Json::canonical($b)) {
                continue;
            }
            if ($k === 'blocks') {
                array_push($out, ...self::blocks(Data::maps($before, 'blocks'), Data::maps($after, 'blocks')));
            } else {
                self::walk($k, $a, $b, $out);
            }
        }

        return array_slice($out, 0, $max);
    }

    /** @param list<array{field: string, change: string, before?: string, after?: string}> $out */
    private static function walk(string $path, mixed $a, mixed $b, array &$out): void
    {
        if (Json::canonical($a) === Json::canonical($b)) {
            return;
        }
        if (is_array($a) && is_array($b) && !(array_is_list($a) && array_is_list($b) && count($a) !== count($b))) {
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
                self::walk($path . '.' . $k, $a[$k] ?? null, $b[$k] ?? null, $out);
            }

            return;
        }
        $change = $a === null || $a === [] || $a === '' ? 'added' : ($b === null || $b === [] || $b === '' ? 'removed' : 'changed');
        $out[] = ['field' => $path, 'change' => $change] + ($change === 'added' ? [] : ['before' => self::short($a)]) + ($change === 'removed' ? [] : ['after' => self::short($b)]);
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     *
     * @return list<array{field: string, change: string, before?: string, after?: string}>
     */
    private static function blocks(array $before, array $after): array
    {
        $a = self::flat($before);
        $b = self::flat($after);
        $out = [];
        foreach ($b as $id => $block) {
            if (!isset($a[$id])) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'added', 'after' => self::label($block)];
            }
        }
        foreach ($a as $id => $block) {
            if (!isset($b[$id])) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'removed', 'before' => self::label($block)];
                continue;
            }
            if ($block['component'] !== $b[$id]['component']) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'changed', 'before' => self::label($block), 'after' => self::label($b[$id])];
            } else {
                self::walk('blocks.' . $id, $block['props'] ?? [], $b[$id]['props'] ?? [], $out);
                self::walk('blocks.' . $id . '.by_param', $block['by_param'] ?? [], $b[$id]['by_param'] ?? [], $out);
                self::walk('blocks.' . $id . '.keep_campaign', $block['keep_campaign'] ?? null, $b[$id]['keep_campaign'] ?? null, $out);
                self::walk('blocks.' . $id . '.style', $block['style'] ?? [], $b[$id]['style'] ?? [], $out);
            }
        }
        $common = array_values(array_intersect(array_keys($a), array_keys($b)));
        if ($common !== array_values(array_intersect(array_keys($b), array_keys($a)))) {
            $out[] = ['field' => 'blocks', 'change' => 'reordered'];
        }

        return $out;
    }

    /**
     * Nome do componente e o começo do texto dele, para reconhecer o bloco sem abrir a página.
     *
     * @param array<string, mixed> $b
     */
    private static function label(array $b): string
    {
        $texts = [];
        $props = Data::map($b, 'props');
        array_walk_recursive($props, static function (mixed $v) use (&$texts): void {
            // Frase tem espaço ou marcação; identificador, endereço e opção não têm.
            if (is_string($v) && preg_match('/[\s<]/', $v) === 1) {
                $texts[] = $v;
            }
        });
        $title = Data::str($b, 'props.title');

        return trim(Data::str($b, 'component') . ': ' . Text::excerpt(implode(' ', $title !== '' && !in_array($title, $texts, true) ? [$title, ...$texts] : $texts), 140), ': ');
    }

    /**
     * @param list<array<string, mixed>> $tree
     *
     * @return array<string, array<string, mixed>>
     */
    private static function flat(array $tree): array
    {
        $out = [];
        foreach ($tree as $b) {
            $out[Data::str($b, 'id')] = $b;
            $out += self::flat(Data::maps($b, 'children'));
        }

        return $out;
    }

    private static function short(mixed $v): string
    {
        return is_string($v) ? Text::excerpt($v, 140) : (is_bool($v) ? ($v ? 'true' : 'false') : Text::excerpt(Json::encode($v), 140));
    }
}
