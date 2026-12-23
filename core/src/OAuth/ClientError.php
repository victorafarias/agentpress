<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

/** Recusa ao identificar ou registrar um aplicativo. A mensagem vai para quem desenvolve o aplicativo. */
final class ClientError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
