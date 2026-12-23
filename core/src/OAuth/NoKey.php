<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use League\OAuth2\Server\CryptKeyInterface;

/** A biblioteca pede uma chave de assinatura. Com tokens opacos, ela não é usada. */
final class NoKey implements CryptKeyInterface
{
    public function getKeyPath(): string
    {
        return '';
    }

    public function getPassPhrase(): ?string
    {
        return null;
    }

    public function getKeyContents(): string
    {
        return '';
    }
}
