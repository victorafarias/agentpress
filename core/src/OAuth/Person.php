<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\Entities\UserEntityInterface;

/** Quem autorizou o acesso. */
final readonly class Person implements UserEntityInterface
{
    public function __construct(private int $id)
    {
    }

    public function getIdentifier(): string
    {
        return 'u' . $this->id;
    }
}
