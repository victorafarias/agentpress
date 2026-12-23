<?php

declare(strict_types=1);

namespace AgentPress\Theme\Twig;

use AgentPress\Theme\Limits;
use Twig\Compiler;
use Twig\Node\Expression\Binary\ConcatBinary;

final class BoundedConcat extends ConcatBinary
{
    public function compile(Compiler $compiler): void
    {
        $compiler->raw('\\' . Limits::class . '::concat(')->subcompile($this->getNode('left'))->raw(', ')->subcompile($this->getNode('right'))->raw(')');
    }
}
