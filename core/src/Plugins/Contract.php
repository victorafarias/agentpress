<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Kernel\Version;
use AgentPress\Support\Data;

/**
 * O que a API de plugins promete, lido do próprio código. Uma cópia de cada versão publicada fica em docs/contratos,
 * e um teste compara: o que já foi prometido não pode sumir nem mudar sem trocar o primeiro número da versão.
 */
final class Contract
{
    private const DIR = __DIR__ . '/../Plugin';

    /** @return array{api: string, classes: array<string, array<string, mixed>>, manifest: array<string, mixed>} */
    public static function describe(): array
    {
        $classes = [];
        foreach (glob(self::DIR . '/*.php') ?: [] as $f) {
            $name = basename($f, '.php');
            $class = 'AgentPress\\Plugin\\' . $name;
            if (class_exists($class) || interface_exists($class)) {
                $classes[$name] = self::members(new \ReflectionClass($class));
            }
        }
        ksort($classes);

        return ['api' => Version::PLUGIN_API, 'classes' => $classes, 'manifest' => Manifest::schema()];
    }

    /**
     * @param \ReflectionClass<object> $c
     *
     * @return array<string, mixed>
     */
    private static function members(\ReflectionClass $c): array
    {
        // A partir do PHP 8.5, a reflexão troca "self" pelo nome da classe. O contrato é o mesmo em todas as versões.
        $type = static fn (?\ReflectionType $t): string => (string) preg_replace('/\\b' . preg_quote($c->getName(), '/') . '\\b(?!\\\\)/', 'self', (string) $t);
        $out = [];
        foreach ($c->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC) as $k) {
            $out[$k->getName()] = ['constant' => $k->getValue()];
        }
        foreach ($c->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
            if ($p->getDeclaringClass()->getName() === $c->getName()) {
                $out['$' . $p->getName()] = ['type' => $type($p->getType())];
            }
        }
        foreach ($c->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->getDeclaringClass()->getName() !== $c->getName() || str_contains((string) $m->getDocComment(), '@internal')) {
                continue;
            }
            $params = [];
            foreach ($m->getParameters() as $a) {
                $params[] = ['name' => $a->getName(), 'type' => $type($a->getType())] + ($a->isDefaultValueAvailable() ? ['default' => $a->getDefaultValue()] : []);
            }
            $out[$m->getName() . '()'] = ['static' => $m->isStatic(), 'params' => $params, 'returns' => $type($m->getReturnType())];
        }
        ksort($out);

        return $out;
    }

    /**
     * O que quebraria um plugin escrito para a versão antiga.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     *
     * @return list<string>
     */
    public static function breaks(array $old, array $new): array
    {
        $out = [];
        foreach (Data::map($old, 'classes') as $class => $members) {
            $now = Data::map($new, 'classes.' . $class);
            foreach (Data::toMap($members) as $name => $was) {
                $is = Data::toMap($now[$name] ?? null);
                if ($is === []) {
                    $out[] = "$class: $name";
                    continue;
                }
                foreach (self::member(Data::toMap($was), $is, $class === 'Plugin') as $why) {
                    $out[] = "$class: $name: $why";
                }
            }
            if ($class === 'Plugin' && count($now) > count(Data::toMap($members))) {
                // Quem já implementa a interface não tem o método novo.
                $out[] = 'Plugin: método novo na interface';
            }
        }

        return [...$out, ...self::schema(Data::map($old, 'manifest'), Data::map($new, 'manifest'), 'plugin.json')];
    }

    /**
     * @param array<string, mixed> $was
     * @param array<string, mixed> $is
     *
     * @return list<string>
     */
    private static function member(array $was, array $is, bool $strict): array
    {
        $out = [];
        foreach (['constant', 'type', 'static', 'returns'] as $k) {
            $a = $was[$k] ?? null;
            $b = $is[$k] ?? null;
            // Uma lista de valores aceitos pode crescer.
            if ($a !== $b && !(is_array($a) && array_diff(Data::strings($was, $k), Data::strings($is, $k)) === [])) {
                $out[] = $k;
            }
        }
        $now = Data::maps($is, 'params');
        foreach (Data::maps($was, 'params') as $i => $p) {
            if (($now[$i] ?? null) !== $p) {
                $out[] = 'parâmetro $' . Data::str($p, 'name');
            }
        }
        foreach (array_slice($now, count(Data::maps($was, 'params'))) as $p) {
            if ($strict || !array_key_exists('default', $p)) {
                $out[] = 'parâmetro novo obrigatório $' . Data::str($p, 'name');
            }
        }

        return $out;
    }

    /**
     * Um plugin.json aceito antes continua aceito.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     *
     * @return list<string>
     */
    private static function schema(array $old, array $new, string $at): array
    {
        $out = [];
        foreach (['type', 'pattern', 'additionalProperties', 'format'] as $k) {
            if (($old[$k] ?? null) !== ($new[$k] ?? null)) {
                $out[] = "$at: $k";
            }
        }
        foreach (['maxLength' => 1, 'maxItems' => 1, 'maximum' => 1, 'minimum' => -1, 'minLength' => -1, 'minItems' => -1] as $k => $side) {
            $limit = $new[$k] ?? null;
            if ($limit !== null && (!isset($old[$k]) || $side * (Data::toInt($limit) - Data::toInt($old[$k])) < 0)) {
                $out[] = "$at: $k";
            }
        }
        if (isset($new['enum']) && (!isset($old['enum']) || array_diff(Data::strings($old, 'enum'), Data::strings($new, 'enum')) !== [])) {
            $out[] = "$at: enum";
        }
        if (array_diff(Data::strings($new, 'required'), Data::strings($old, 'required')) !== []) {
            $out[] = "$at: required";
        }
        foreach (Data::map($old, 'properties') as $name => $p) {
            $now = Data::map($new, 'properties')[$name] ?? null;
            $out = is_array($now) ? [...$out, ...self::schema(Data::toMap($p), Data::toMap($now), "$at.$name")] : [...$out, "$at.$name"];
        }
        if (is_array($old['items'] ?? null)) {
            $out = [...$out, ...self::schema(Data::map($old, 'items'), Data::map($new, 'items'), $at . '[]')];
        }

        return $out;
    }
}
