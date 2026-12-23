<?php

declare(strict_types=1);

namespace AgentPress\Support;

final class Json
{
    public static function encode(mixed $v, int $flags = 0): string
    {
        return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | $flags);
    }

    /** @return array<string, mixed> */
    public static function map(mixed $json): array
    {
        return is_string($json) && $json !== '' ? Data::toMap(json_decode($json, true, 128)) : Data::toMap($json);
    }

    /** @return list<mixed> */
    public static function list(mixed $json): array
    {
        $v = is_string($json) && $json !== '' ? json_decode($json, true, 128) : $json;

        return is_array($v) ? array_values($v) : [];
    }

    /** @return list<string> */
    public static function strings(mixed $json): array
    {
        return array_values(array_filter(self::list($json), is_string(...)));
    }

    /** Forma canônica: a ordem das chaves não muda o hash. */
    public static function canonical(mixed $v): string
    {
        return self::encode(self::sort($v));
    }

    public static function hash(mixed $v): string
    {
        return hash('sha256', self::canonical($v), true);
    }

    private static function sort(mixed $v): mixed
    {
        if (!is_array($v)) {
            return $v;
        }
        if (!array_is_list($v)) {
            ksort($v, SORT_STRING);
        }

        return array_map(self::sort(...), $v);
    }
}
