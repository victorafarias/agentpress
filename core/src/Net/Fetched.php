<?php

declare(strict_types=1);

namespace AgentPress\Net;

final readonly class Fetched
{
    public function __construct(public string $body, public string $type)
    {
    }
}
