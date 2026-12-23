<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

/** Atalhos para escrever esquemas JSON de entrada e saída sem repetição. */
final class S
{
    /**
     * @param array<string, array<string, mixed>> $props
     * @param list<string> $required
     *
     * @return array<string, mixed>
     */
    public static function obj(array $props, array $required = [], string $desc = '', bool $extra = false): array
    {
        return array_filter(['type' => 'object', 'description' => $desc, 'properties' => $props === [] ? new \stdClass() : $props, 'required' => $required], static fn (mixed $v): bool => $v !== '' && $v !== []) + ['additionalProperties' => $extra];
    }

    /** @return array<string, mixed> */
    public static function str(string $desc = '', int $max = 0, string $pattern = ''): array
    {
        return ['type' => 'string'] + ($desc === '' ? [] : ['description' => $desc]) + ($max > 0 ? ['maxLength' => $max] : []) + ($pattern === '' ? [] : ['pattern' => $pattern]);
    }

    /** @return array<string, mixed> */
    public static function id(string $desc): array
    {
        return ['type' => 'string', 'description' => $desc, 'pattern' => '^[0-7][0-9A-HJKMNP-TV-Z]{25}$'];
    }

    /**
     * @param list<string> $values
     *
     * @return array<string, mixed>
     */
    public static function enum(array $values, string $desc = ''): array
    {
        return ['type' => 'string', 'enum' => $values] + ($desc === '' ? [] : ['description' => $desc]);
    }

    /** @return array<string, mixed> */
    public static function int(string $desc = '', ?int $min = null, ?int $max = null): array
    {
        return ['type' => 'integer'] + ($desc === '' ? [] : ['description' => $desc]) + ($min === null ? [] : ['minimum' => $min]) + ($max === null ? [] : ['maximum' => $max]);
    }

    /** @return array<string, mixed> */
    public static function num(string $desc = ''): array
    {
        return ['type' => 'number'] + ($desc === '' ? [] : ['description' => $desc]);
    }

    /** @return array<string, mixed> */
    public static function bool(string $desc = ''): array
    {
        return ['type' => 'boolean'] + ($desc === '' ? [] : ['description' => $desc]);
    }

    /**
     * @param array<string, mixed> $items
     *
     * @return array<string, mixed>
     */
    public static function arr(array $items, string $desc = '', int $max = 0): array
    {
        return ['type' => 'array', 'items' => $items === [] ? new \stdClass() : $items] + ($desc === '' ? [] : ['description' => $desc]) + ($max > 0 ? ['maxItems' => $max] : []);
    }

    /**
     * Objeto livre.
     *
     * @return array<string, mixed>
     */
    public static function map(string $desc = ''): array
    {
        return ['type' => 'object'] + ($desc === '' ? [] : ['description' => $desc]);
    }

    /**
     * Qualquer valor JSON.
     *
     * @return array<string, mixed>
     */
    public static function any(string $desc): array
    {
        return ['description' => $desc];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function nullable(array $schema): array
    {
        $schema['type'] = [is_string($schema['type'] ?? null) ? $schema['type'] : 'string', 'null'];

        return $schema;
    }

    /** @return array<string, mixed> */
    public static function changeset(): array
    {
        return self::id('Open changeset that receives this edit. Get one with changeset_open.');
    }
}
