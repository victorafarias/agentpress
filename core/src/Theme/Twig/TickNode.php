<?php

declare(strict_types=1);

namespace AgentPress\Theme\Twig;

use AgentPress\Theme\Limits;
use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/** Confere o relógio e a memória a cada volta de um laço, ou o tamanho de uma variável recém-gravada. */
#[YieldReady]
final class TickNode extends Node
{
    public function __construct(int $line, private readonly ?string $variable = null)
    {
        parent::__construct([], [], $line);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->write('\\' . Limits::class . ($this->variable === null ? '::tick();' : '::size($context[' . var_export($this->variable, true) . '] ?? null);') . "\n");
    }
}
