<?php

declare(strict_types=1);

namespace AgentPress\Http;

/** Erro com texto que pode ser mostrado. $key é uma chave de tradução. */
final class HttpError extends \RuntimeException
{
    /** @param array<string, string|int> $params */
    public function __construct(public readonly int $status, public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key, $status);
    }
}
