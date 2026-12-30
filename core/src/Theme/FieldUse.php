<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Support\Data;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\Variable\ContextVariable;
use Twig\Node\ForNode;
use Twig\Node\IfNode;
use Twig\Node\Node;
use Twig\Node\SetNode;

/**
 * Quais campos de um componente o template lê. Um campo que ninguém lê aparece no painel, é preenchido por uma pessoa e não muda nada na página.
 * Na dúvida, o campo conta como lido: um aviso errado faria alguém tirar o que funciona.
 *
 * Um caminho são os nomes a partir de props. O asterisco é um item qualquer de uma lista, ou um nome que só se sabe ao mostrar.
 *
 * @phpstan-type Path list<string>
 */
final class FieldUse
{
    private const ANY = '*';
    /** Filtros que devolvem a mesma lista, ou parte dela. */
    private const SAME = ['slice', 'reverse', 'sort', 'default'];
    private const ONE = ['first', 'last'];

    /** @var array<string, list<Path>> variáveis do template que guardam um campo, ou parte dele */
    private array $names = ['props' => [[]]];

    /** @var array<string, Path> lidos, mas só na parte citada: o resto do campo pode não ser */
    private array $touched = [];

    /** @var array<string, Path> usados por inteiro: tudo dentro deles conta */
    private array $whole = [];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return list<string> caminhos, como items.question. De um campo que ninguém lê, só o nome dele
     */
    public static function unused(Node $template, array $schema): array
    {
        $u = new self();
        // Duas passadas: uma variável pode ser lida antes do ponto do template em que recebe o campo, dentro de uma repetição.
        $u->walk($template);
        $u->walk($template);

        return $u->missing($schema, []);
    }

    /**
     * @param array<string, mixed> $schema
     * @param Path $at
     *
     * @return list<string>
     */
    private function missing(array $schema, array $at): array
    {
        $out = [];
        foreach (Data::map($schema, 'properties') as $name => $p) {
            $path = [...$at, (string) $name];
            if (!$this->read($path)) {
                $out[] = implode('.', array_diff($path, [self::ANY]));
                continue;
            }
            $p = Data::toMap($p);
            $list = Data::str($p, 'type') === 'array';
            array_push($out, ...$this->missing($list ? Data::map($p, 'items') : $p, $list ? [...$path, self::ANY] : $path));
        }

        return $out;
    }

    /** @param Path $path */
    private function read(array $path): bool
    {
        foreach ($this->whole as $w) {
            if (count($w) <= count($path) && self::fits($w, array_slice($path, 0, count($w)))) {
                return true;
            }
        }
        foreach ([...$this->touched, ...$this->whole] as $t) {
            // Quem lê items.question lê items.
            if (count($t) >= count($path) && self::fits(array_slice($t, 0, count($path)), $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Path $a
     * @param Path $b do mesmo tamanho
     */
    private static function fits(array $a, array $b): bool
    {
        foreach ($a as $i => $x) {
            if ($x !== $b[$i] && $x !== self::ANY && $b[$i] !== self::ANY) {
                return false;
            }
        }

        return true;
    }

    private function walk(Node $n): void
    {
        $paths = $this->resolve($n);
        if ($paths !== null) {
            foreach ($paths as $p) {
                $this->whole[implode('.', $p)] = $p;
            }
            $this->inside($n);

            return;
        }
        $done = [];
        if ($n instanceof ForNode) {
            $done = ['seq', 'key_target', 'value_target'];
            $this->bind($n->getNode('value_target'), $n->getNode('seq'), true);
        } elseif ($n instanceof SetNode && count($n->getNode('names')) === 1) {
            $done = ['names', 'values'];
            $values = $n->getNode('values');
            foreach ($n->getNode('names') as $name) {
                $this->bind($name, $this->resolve($values) === null && count($values) === 1 ? $values->getNode((string) array_key_first(iterator_to_array($values))) : $values, false);
            }
        } elseif ($n instanceof IfNode) {
            foreach ($n->getNode('tests') as $i => $t) {
                // {% if props.items %} lê items, e nada do que há dentro de cada um.
                (int) $i % 2 === 0 && $this->resolve($t) !== null ? $this->touch($t) : $this->walk($t);
            }
            $done = ['tests'];
        }
        foreach ($n as $name => $child) {
            if (!in_array($name, $done, true)) {
                $this->walk($child);
            }
        }
    }

    /** Uma variável que recebe um campo, ou cada item dele, é outro nome para o mesmo campo. */
    private function bind(Node $target, Node $value, bool $each): void
    {
        $paths = $this->resolve($value);
        if ($paths === null) {
            $this->walk($value);

            return;
        }
        $this->touch($value);
        $name = Data::toStr($target->hasAttribute('name') ? $target->getAttribute('name') : '');
        foreach ($paths as $p) {
            $p = $each ? [...$p, self::ANY] : $p;
            if (!in_array($p, $this->names[$name] ?? [], true) && count($p) < 12) {
                $this->names[$name][] = $p;
            }
        }
    }

    private function touch(Node $n): void
    {
        foreach ($this->resolve($n) ?? [] as $p) {
            if ($p !== []) {
                $this->touched[implode('.', $p)] = $p;
            }
        }
        $this->inside($n);
    }

    /** O que há dentro de uma citação, como o índice em props.items[props.chosen] ou o valor de default(props.other). */
    private function inside(Node $n): void
    {
        if ($n instanceof GetAttrExpression) {
            $n->getNode('attribute') instanceof ConstantExpression || $this->walk($n->getNode('attribute'));
            $this->inside($n->getNode('node'));
        } elseif ($n instanceof FilterExpression) {
            $this->walk($n->getNode('arguments'));
            $this->inside($n->getNode('node'));
        }
    }

    /**
     * O campo que uma expressão cita, se ela só cita um campo.
     *
     * @return list<Path>|null
     */
    private function resolve(Node $n): ?array
    {
        if ($n instanceof ContextVariable) {
            $name = Data::toStr($n->getAttribute('name'));

            return $name === '_context' ? [[]] : $this->names[$name] ?? null;
        }
        if ($n instanceof GetAttrExpression) {
            $a = $n->getNode('attribute');
            $k = $a instanceof ConstantExpression ? Data::toStr($a->getAttribute('value')) : self::ANY;

            return $this->under($n->getNode('node'), ctype_digit($k) ? self::ANY : $k);
        }
        if ($n instanceof FilterExpression) {
            $f = Data::toStr($n->getAttribute('name'));

            return in_array($f, self::SAME, true) ? $this->resolve($n->getNode('node')) : (in_array($f, self::ONE, true) ? $this->under($n->getNode('node'), self::ANY) : null);
        }

        return null;
    }

    /** @return list<Path>|null */
    private function under(Node $n, string $name): ?array
    {
        $paths = $this->resolve($n);

        return $paths === null ? null : array_map(static fn (array $p): array => [...$p, $name], $paths);
    }
}
