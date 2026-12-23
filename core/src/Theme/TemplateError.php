<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/** O template não pôde ser compilado ou executado. $atLine é a linha no texto original, ou 0. */
final class TemplateError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $atLine = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
