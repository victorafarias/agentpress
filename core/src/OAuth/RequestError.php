<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

/** Pedido de autorização recusado. Com $redirect, o aplicativo recebe o erro; sem ele, a pessoa vê uma página. */
final class RequestError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly ?string $redirect = null, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
