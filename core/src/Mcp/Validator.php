<?php

declare(strict_types=1);

namespace AgentPress\Mcp;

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
        $sch = json_decode(Json::encode($schema), false);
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
}
