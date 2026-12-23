<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/**
 * Freios de um template de site: tempo, memória, tamanho de texto e de lista.
 * O código compilado pelo Twig restrito chama estas funções no lugar das originais.
 */
final class Limits
{
    public const TEXT = 524_288;
    public const ITEMS = 2_000;
    private const SECONDS = 1.5;
    private const MEMORY = 33_554_432;

    private static float $end = 0.0;
    private static int $memory = 0;

    /**
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public static function run(\Closure $fn): mixed
    {
        // Um bloco dentro de outro não ganha tempo extra.
        [$end, $memory] = [self::$end, self::$memory];
        $outer = $end > 0.0;
        if (!$outer) {
            self::$end = microtime(true) + self::SECONDS;
            self::$memory = memory_get_usage() + self::MEMORY;
        }
        try {
            return $fn();
        } finally {
            [self::$end, self::$memory] = [$end, $memory];
        }
    }

    public static function tick(): void
    {
        if (self::$end > 0.0 && microtime(true) > self::$end) {
            throw new LimitReached('time');
        }
        if (self::$memory > 0 && memory_get_usage() > self::$memory) {
            throw new LimitReached('memory');
        }
    }

    private static function text(mixed $v): string
    {
        return is_string($v) ? $v : (is_scalar($v) || $v instanceof \Stringable ? (string) $v : '');
    }

    public static function concat(mixed $a, mixed $b): string
    {
        self::tick();
        $a = self::text($a);
        $b = self::text($b);
        if (strlen($a) + strlen($b) > self::TEXT) {
            throw new LimitReached('text');
        }

        return $a . $b;
    }

    /** @return list<int|float|string> */
    public static function range(mixed $from, mixed $to, mixed $step = 1): array
    {
        self::tick();
        if (is_numeric($from) && is_numeric($to)) {
            $s = is_numeric($step) && (float) $step !== 0.0 ? abs((float) $step) : 1.0;
            if (abs((float) $to - (float) $from) / $s > self::ITEMS) {
                throw new LimitReached('list');
            }

            return range($from + 0, $to + 0, $s == (int) $s ? (int) $s : $s);
        }

        return range(substr(self::text($from), 0, 1), substr(self::text($to), 0, 1));
    }

    /**
     * @param array<array-key, mixed> $pairs
     */
    public static function replace(mixed $s, array $pairs): string
    {
        self::tick();
        $s = self::text($s);
        $size = strlen($s);
        $map = [];
        foreach ($pairs as $k => $v) {
            $k = (string) $k;
            $v = self::text($v);
            if ($k !== '') {
                $size += substr_count($s, $k) * strlen($v);
                $map[$k] = $v;
            }
        }
        if ($size > self::TEXT) {
            throw new LimitReached('text');
        }

        return $map === [] ? $s : strtr($s, $map);
    }

    public static function join(mixed $list, mixed $glue = '', mixed $and = null): string
    {
        self::tick();
        $parts = is_iterable($list) ? array_map(self::text(...), is_array($list) ? array_values($list) : iterator_to_array($list, false)) : [self::text($list)];
        $glue = self::text($glue);
        if (array_sum(array_map(strlen(...), $parts)) + strlen($glue) * count($parts) > self::TEXT) {
            throw new LimitReached('text');
        }
        if ($and === null || count($parts) < 2) {
            return implode($glue, $parts);
        }
        $last = array_pop($parts);

        return implode($glue, $parts) . self::text($and) . $last;
    }

    /**
     * @param array<array-key, mixed> ...$lists
     *
     * @return array<array-key, mixed>
     */
    public static function merge(array ...$lists): array
    {
        self::tick();
        if (array_sum(array_map(count(...), $lists)) > self::ITEMS) {
            throw new LimitReached('list');
        }

        return array_merge(...$lists);
    }

    public static function size(mixed $v): void
    {
        self::tick();
        if ((is_string($v) || $v instanceof \Stringable) && strlen((string) $v) > self::TEXT) {
            throw new LimitReached('text');
        }
    }
}
