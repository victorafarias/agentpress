<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/**
 * O que mudou entre duas versões: em resumo, com o pedaço em volta da primeira diferença, ou por inteiro, para conferir e aplicar.
 *
 * @phpstan-type Change array{field: string, change: string, line?: int, before?: mixed, after?: mixed, diff?: string}
 */
final class Diff
{
    /** Campos de código: as marcações fazem parte do texto. */
    private const CODE = ['template', 'css', 'base_css', 'custom_css', 'svg'];
    private const SHORT = 140;

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @param bool $full valores inteiros, e diferença por linhas nos textos longos. Também do que acabou de nascer
     *
     * @return list<Change>
     */
    public static function of(?array $before, ?array $after, int $max = 40, bool $full = false): array
    {
        $out = [];
        if (!$full && ($before === null || $after === null)) {
            return $out;
        }
        [$before, $after] = [$before ?? [], $after ?? []];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $k) {
            $a = $before[$k] ?? null;
            $b = $after[$k] ?? null;
            if (Json::canonical($a) === Json::canonical($b)) {
                continue;
            }
            if ($k === 'blocks') {
                array_push($out, ...self::blocks(Data::maps($before, 'blocks'), Data::maps($after, 'blocks'), $full));
            } else {
                self::walk($k, $a, $b, $out, $full);
            }
        }

        return array_slice($out, 0, $max);
    }

    /** @param list<Change> $out */
    private static function walk(string $path, mixed $a, mixed $b, array &$out, bool $full): void
    {
        if (Json::canonical($a) === Json::canonical($b)) {
            return;
        }
        if (is_array($a) && is_array($b) && !(array_is_list($a) && array_is_list($b) && count($a) !== count($b))) {
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
                self::walk($path . '.' . $k, $a[$k] ?? null, $b[$k] ?? null, $out, $full);
            }

            return;
        }
        $change = $a === null || $a === [] || $a === '' ? 'added' : ($b === null || $b === [] || $b === '' ? 'removed' : 'changed');
        $item = ['field' => $path, 'change' => $change];
        $code = in_array(substr((string) strrchr('.' . $path, '.'), 1), self::CODE, true);
        if ($full && self::long($a ?? '', $b ?? '')) {
            $item['diff'] = LineDiff::unified(Data::toStr($a), Data::toStr($b));
        } elseif (!$full && $change === 'changed') {
            [$line, $item['before'], $item['after']] = self::around(is_string($a) ? $a : Json::encode($a), is_string($b) ? $b : Json::encode($b), $code || !is_string($a) || !is_string($b));
            $item += $line === null ? [] : ['line' => $line];
        } else {
            $show = static fn (mixed $v): mixed => $full ? $v : ($code && is_string($v) ? self::cut($v, 0) : Text::excerpt(is_string($v) ? $v : Json::encode($v), self::SHORT));
            $item += $change === 'added' ? [] : ['before' => $show($a)];
            $item += $change === 'removed' ? [] : ['after' => $show($b)];
        }
        $out[] = $item;
    }

    private static function long(mixed $a, mixed $b): bool
    {
        return is_string($a) && is_string($b) && (max(strlen($a), strlen($b)) > self::SHORT || str_contains($a . $b, "\n"));
    }

    /**
     * Um pedaço de cada lado, em volta da primeira diferença. O começo de um texto longo quase nunca é o que mudou.
     *
     * @return array{int|null, string, string} a linha, em texto com várias, e os dois pedaços
     */
    private static function around(string $a, string $b, bool $raw): array
    {
        if (!$raw) {
            // Quem lê quer o texto, a não ser que só a marcação tenha mudado, como o endereço de um link.
            [$x, $y] = [Text::excerpt($a, PHP_INT_MAX), Text::excerpt($b, PHP_INT_MAX)];
            [$a, $b] = $x === $y ? [$a, $b] : [$x, $y];
        }
        $at = strspn($a ^ $b, "\0");
        // No meio de uma letra com acento, volta ao começo dela.
        while ($at > 0 && ((ord($a[$at] ?? 'a') & 0xC0) === 0x80 || (ord($b[$at] ?? 'a') & 0xC0) === 0x80)) {
            --$at;
        }
        $line = (int) strrpos("\n" . substr($a, 0, $at), "\n");
        $from = strlen($a) <= self::SHORT && strlen($b) <= self::SHORT ? 0 : ($at - $line <= 60 ? $line : $at - 40);
        while ($from > 0 && (ord($b[$from] ?? 'a') & 0xC0) === 0x80) {
            --$from;
        }
        [$x, $y] = [self::cut($a, $from), self::cut($b, $from)];
        if ($x === $y) {
            // Só espaços mudaram: então são eles que precisam aparecer.
            [$x, $y] = [mb_strcut($a, $from, self::SHORT), mb_strcut($b, $from, self::SHORT)];
        }

        return [$raw && str_contains($b, "\n") ? substr_count($b, "\n", 0, $at) + 1 : null, $x, $y];
    }

    /** Em uma linha, a partir de um ponto, com reticências onde o texto continua. */
    private static function cut(string $s, int $from): string
    {
        $whole = $from === 0 || ($s[$from - 1] ?? '') === "\n";
        $s = substr($s, $from);
        $cut = mb_substr($s, 0, self::SHORT);

        return ($whole || $s === '' ? '' : '…') . trim((string) preg_replace('/\s+/u', ' ', $cut)) . (strlen($cut) < strlen($s) ? '…' : '');
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     *
     * @return list<Change>
     */
    private static function blocks(array $before, array $after, bool $full): array
    {
        $a = self::flat($before);
        $b = self::flat($after);
        $out = [];
        foreach ($b as $id => $block) {
            if (!isset($a[$id])) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'added', 'after' => $full ? array_diff_key($block, ['children' => 1]) : self::label($block)];
            }
        }
        foreach ($a as $id => $block) {
            if (!isset($b[$id])) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'removed', 'before' => $full ? array_diff_key($block, ['children' => 1]) : self::label($block)];
                continue;
            }
            if ($block['component'] !== $b[$id]['component']) {
                $out[] = ['field' => 'blocks.' . $id, 'change' => 'changed'] + ($full ? ['before' => array_diff_key($block, ['children' => 1]), 'after' => array_diff_key($b[$id], ['children' => 1])] : ['before' => self::label($block), 'after' => self::label($b[$id])]);
            } else {
                self::walk('blocks.' . $id, $block['props'] ?? [], $b[$id]['props'] ?? [], $out, $full);
                self::walk('blocks.' . $id . '.by_param', $block['by_param'] ?? [], $b[$id]['by_param'] ?? [], $out, $full);
                self::walk('blocks.' . $id . '.keep_campaign', $block['keep_campaign'] ?? null, $b[$id]['keep_campaign'] ?? null, $out, $full);
                self::walk('blocks.' . $id . '.style', $block['style'] ?? [], $b[$id]['style'] ?? [], $out, $full);
            }
        }
        $common = array_values(array_intersect(array_keys($a), array_keys($b)));
        if ($common !== array_values(array_intersect(array_keys($b), array_keys($a)))) {
            $out[] = ['field' => 'blocks', 'change' => 'reordered'] + ($full ? ['before' => array_keys($a), 'after' => array_keys($b)] : []);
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
}
