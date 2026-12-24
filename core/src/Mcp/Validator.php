<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator as Opis;

/** Confere dados com um esquema JSON e aponta cada campo que falhou. */
final class Validator
{
    /**
     * @param array<string, mixed> $schema
     *
     * @return list<array{field: string, problem: string}>
     */
    public static function errors(mixed $data, array $schema): array
    {
        $v = new Opis();
        $v->setMaxErrors(8);
        $v->setStopAtFirstError(false);
        $doc = json_decode(Json::encode(self::objects($data, $schema)), false);
        $sch = json_decode(Json::encode(self::keywords($schema)), false);
        $r = $v->validate($doc, is_object($sch) ? $sch : new \stdClass());
        $e = $r->error();
        if ($e === null) {
            return [];
        }
        $out = [];
        $f = new ErrorFormatter();
        foreach ($f->format($e, true) as $path => $msgs) {
            foreach (is_array($msgs) ? $msgs : [$msgs] as $m) {
                $out[] = ['field' => $path === '/' ? '' : str_replace('/', '.', ltrim((string) $path, '/')), 'problem' => is_string($m) ? $m : 'invalid'];
            }
        }

        return array_slice($out, 0, 8);
    }

    /**
     * "properties": {} lido de um JSON vira lista vazia no PHP, e o validador recusa.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return array<array-key, mixed>
     */
    private static function keywords(array $schema): array
    {
        foreach ($schema as $k => $v) {
            if ($v === [] && in_array($k, ['properties', 'patternProperties', 'items'], true)) {
                $schema[$k] = new \stdClass();
            } elseif (is_array($v)) {
                $schema[$k] = self::keywords($v);
            }
        }

        return $schema;
    }

    /**
     * Um objeto vazio chega do PHP como lista vazia. O esquema diz qual dos dois era.
     *
     * @param array<array-key, mixed> $schema
     */
    public static function objects(mixed $data, array $schema): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $type = $schema['type'] ?? null;
        $isObj = $type === 'object' || (is_array($type) && in_array('object', $type, true));
        if ($data === []) {
            return $isObj ? new \stdClass() : $data;
        }
        $props = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $items = is_array($schema['items'] ?? null) ? $schema['items'] : [];
        foreach ($data as $k => $v) {
            $sub = array_is_list($data) && !$isObj ? $items : ($props[$k] ?? []);
            $data[$k] = self::objects($v, is_array($sub) ? $sub : []);
        }

        return $data;
    }

    /**
     * Problemas de um esquema de entrada escrito por um plugin. Um esquema inválido quebraria a lista de ferramentas inteira.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return list<string>
     */
    public static function schemaErrors(array $schema, string $at = 'input'): array
    {
        $out = [];
        $type = $schema['type'] ?? ($at === 'input' ? 'object' : null);
        if ($at === 'input' && $type !== 'object') {
            $out[] = 'the type of "input" must be "object"';
        }
        foreach (is_array($type) ? $type : [$type] as $t) {
            if ($t !== null && !in_array($t, ['object', 'string', 'number', 'integer', 'boolean', 'array', 'null'], true)) {
                $out[] = "$at.type is not a JSON Schema type";
            }
        }
        foreach (['properties', 'items'] as $k) {
            if (isset($schema[$k]) && !is_array($schema[$k])) {
                $out[] = "$at.$k must be an object";
            }
        }
        if (isset($schema['required']) && (!is_array($schema['required']) || !array_is_list($schema['required']))) {
            $out[] = "$at.required must be a list of names";
        }
        foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $p) {
            array_push($out, ...(is_array($p) ? self::schemaErrors($p, "$at.$name") : ["$at.$name must be an object"]));
        }
        if (is_array($schema['items'] ?? null) && $schema['items'] !== []) {
            array_push($out, ...self::schemaErrors($schema['items'], "$at.items"));
        }
        if ($at === 'input' && $out === []) {
            try {
                self::errors(new \stdClass(), Data::toMap(['type' => 'object'] + $schema));
            } catch (\Throwable $e) {
                $out[] = $e->getMessage();
            }
        }

        return $out;
    }
}
