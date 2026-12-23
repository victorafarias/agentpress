<?php

declare(strict_types=1);

namespace AgentPress\Net;

final class FetchError extends \RuntimeException
{
    /** @param string $why invalid_url, private_address, redirect, too_big, unreachable ou status */
    public function __construct(public readonly string $why, public readonly int $status = 0)
    {
        parent::__construct($why . ($status > 0 ? ' ' . $status : ''));
    }
}
