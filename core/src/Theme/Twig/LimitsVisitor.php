<?php

declare(strict_types=1);

namespace AgentPress\Theme\Twig;

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrowFunctionExpression;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\Binary\MatchesBinary;
use Twig\Node\Expression\Binary\ObjectDestructuringSetBinary;
use Twig\Node\Expression\Binary\RangeBinary;
use Twig\Node\Expression\Binary\SequenceDestructuringSetBinary;
use Twig\Node\Expression\Binary\SetBinary;
use Twig\Node\Expression\Unary\SpreadUnary;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\SetNode;
use Twig\NodeVisitor\NodeVisitorInterface;

/** Troca as construções que podem crescer sem limite e recusa as que não têm como ser limitadas. */
final class LimitsVisitor implements NodeVisitorInterface
{
    public function enterNode(Node $node, Environment $env): Node
    {
        $refused = match (true) {
            $node instanceof MatchesBinary => 'the "matches" operator',
            $node instanceof ArrowFunctionExpression => 'arrow functions',
            $node instanceof SpreadUnary => 'the spread operator',
            $node instanceof SetBinary, $node instanceof ObjectDestructuringSetBinary, $node instanceof SequenceDestructuringSetBinary => 'assignment inside an expression (use {% set %})',
            default => null,
        };
        if ($refused !== null) {
            throw new SyntaxError('Site templates cannot use ' . $refused . '.', $node->getTemplateLine(), $node->getSourceContext());
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        $line = $node->getTemplateLine();
        if (($node instanceof ConcatBinary && !$node instanceof BoundedConcat) || ($node instanceof RangeBinary && !$node instanceof BoundedRange)) {
            [$left, $right] = [$node->getNode('left'), $node->getNode('right')];
            if (!$left instanceof AbstractExpression || !$right instanceof AbstractExpression) {
                throw new SyntaxError('Unexpected expression.', $line, $node->getSourceContext());
            }

            return $node instanceof ConcatBinary ? new BoundedConcat($left, $right, $line) : new BoundedRange($left, $right, $line);
        }
        if ($node instanceof ForNode) {
            $node->setNode('body', new Nodes([new TickNode($line), $node->getNode('body')], $line));
        }
        if ($node instanceof SetNode) {
            $ticks = [];
            foreach ($node->getNode('names') as $name) {
                if ($name->hasAttribute('name') && is_string($name->getAttribute('name'))) {
                    $ticks[] = new TickNode($line, $name->getAttribute('name'));
                }
            }

            return new Nodes([$node, ...$ticks], $line);
        }

        return $node;
    }

    /** Depois da visita que registra o que o template usa. */
    public function getPriority(): int
    {
        return 20;
    }
}
