<?php

declare(strict_types=1);

namespace AgentPress\Support;

/**
 * Leitura tipada de dados vindos de fora (JSON, banco, formulário).
 * Nunca lança: devolve o padrão quando o tipo não confere.
 */
final class Data
{
    /** @param array<array-key, mixed> $a */
    public static function get(array $a, string $path): mixed
    {
        if (array_key_exists($path, $a)) {
            return $a[$path];
        }
        foreach (explode('.', $path) as $part) {
            if (!is_array($a) || !array_key_exists($part, $a)) {
                return null;
            }
            $a = $a[$part];
        }

        return $a;
    }

    /** @param array<array-key, mixed> $a */
    public static function str(array $a, string $path, string $default = ''): string
    {
        return self::toStr(self::get($a, $path), $default);
    }

    public static function toStr(mixed $v, string $default = ''): string
    {
        return is_string($v) ? $v : (is_int($v) || is_float($v) ? (string) $v : $default);
    }

    /** @param array<array-key, mixed> $a */
    public static function strOrNull(array $a, string $path): ?string
    {
        $v = self::get($a, $path);

        return is_string($v) || is_int($v) || is_float($v) ? (string) $v : null;
    }

    /** @param array<array-key, mixed> $a */
    public static function int(array $a, string $path, int $default = 0): int
    {
        return self::toInt(self::get($a, $path), $default);
    }

    public static function toInt(mixed $v, int $default = 0): int
    {
        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : (is_bool($v) ? (int) $v : $default));
    }

    /** @param array<array-key, mixed> $a */
    public static function intOrNull(array $a, string $path): ?int
    {
        $v = self::get($a, $path);

        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : null);
    }

    /** @param array<array-key, mixed> $a */
    public static function float(array $a, string $path, float $default = 0.0): float
    {
        $v = self::get($a, $path);

        return is_numeric($v) ? (float) $v : $default;
    }

    /** @param array<array-key, mixed> $a */
    public static function bool(array $a, string $path, bool $default = false): bool
    {
        $v = self::get($a, $path);

        return is_bool($v) ? $v : (is_int($v) || is_string($v) ? filter_var($v, FILTER_VALIDATE_BOOL) : $default);
    }

    /**
     * @param array<array-key, mixed> $a
     *
     * @return array<string, mixed>
     */
    public static function map(array $a, string $path): array
    {
        return self::toMap(self::get($a, $path));
    }

    /** @return array<string, mixed> */
    public static function toMap(mixed $v): array
    {
        if ($v instanceof \stdClass) {
            $v = (array) $v;
        }
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $k => $item) {
            $out[(string) $k] = $item;
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $a
     *
     * @return list<mixed>
     */
    public static function list(array $a, string $path): array
    {
        $v = self::get($a, $path);

        return is_array($v) ? array_values($v) : [];
    }

    /**
     * @param array<array-key, mixed> $a
     *
     * @return list<array<string, mixed>>
     */
    public static function maps(array $a, string $path): array
    {
        return array_map(self::toMap(...), self::list($a, $path));
    }

    /**
     * @param array<array-key, mixed> $a
     *
     * @return list<string>
     */
    public static function strings(array $a, string $path): array
    {
        return array_values(array_filter(self::list($a, $path), is_string(...)));
    }
}
