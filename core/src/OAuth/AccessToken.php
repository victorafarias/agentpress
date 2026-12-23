<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\CryptKeyInterface;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;

/** Token opaco: o cliente recebe um valor aleatório, e o banco guarda só o hash. */
final class AccessToken implements AccessTokenEntityInterface
{
    use EntityTrait;
    use TokenEntityTrait;

    public string $raw = '';

    public function setPrivateKey(CryptKeyInterface $privateKey): void
    {
        // Token opaco não é assinado.
    }

    public function toString(): string
    {
        return $this->raw;
    }
}
