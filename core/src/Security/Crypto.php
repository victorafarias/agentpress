<?php

declare(strict_types=1);

namespace AgentPress\Security;

use AgentPress\Kernel\Config;

/** Cifra e assina com a chave da instalação. Cada uso tem uma subchave própria. */
final readonly class Crypto
{
    public function __construct(private Config $config)
    {
    }

    public function encrypt(string $plain, string $purpose): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return $nonce . sodium_crypto_secretbox($plain, $nonce, $this->key('cifra:' . $purpose));
    }

    public function decrypt(string $cipher, string $purpose): ?string
    {
        if (strlen($cipher) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $r = sodium_crypto_secretbox_open(substr($cipher, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($cipher, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key('cifra:' . $purpose));

        return $r === false ? null : $r;
    }

    public function mac(string $data, string $purpose): string
    {
        return hash_hmac('sha256', $data, $this->key('mac:' . $purpose), true);
    }

    public function sign(string $data, string $purpose): string
    {
        return rtrim(strtr(base64_encode(substr($this->mac($data, $purpose), 0, 24)), '+/', '-_'), '=');
    }

    public function verify(string $data, string $signature, string $purpose): bool
    {
        return hash_equals($this->sign($data, $purpose), $signature);
    }

    /** @return non-empty-string */
    private function key(string $purpose): string
    {
        return hash_hmac('sha256', $purpose, $this->config->key(), true);
    }
}
