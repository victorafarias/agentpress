<?php

declare(strict_types=1);

namespace AgentPress\OAuth;

use AgentPress\Security\Crypto;
use League\OAuth2\Server\Grant\AuthCodeGrant;

/** Código de autorização cifrado com a chave da instalação, em vez de uma chave só para isso. */
final class CodeGrant extends AuthCodeGrant
{
    public function __construct(Grants $grants, private readonly Crypto $crypto)
    {
        parent::__construct($grants, $grants, new \DateInterval('PT5M'));
        $this->setRefreshTokenTTL(new \DateInterval('P30D'));
        // PKCE é obrigatório para todos, e quem confere é Server, que sabe devolver o erro ao aplicativo.
        $this->disableRequireCodeChallengeForPublicClients();
    }

    protected function encrypt(string $unencryptedData): string
    {
        return rtrim(strtr(base64_encode($this->crypto->encrypt($unencryptedData, 'oauth-codigo')), '+/', '-_'), '=');
    }

    protected function decrypt(string $encryptedData): string
    {
        return $this->crypto->decrypt((string) base64_decode(strtr($encryptedData, '-_', '+/'), true), 'oauth-codigo') ?? throw new \InvalidArgumentException('code');
    }
}
