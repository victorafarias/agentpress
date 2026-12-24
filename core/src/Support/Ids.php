<?php

declare(strict_types=1);

namespace AgentPress\Support;

use Symfony\Component\Uid\Ulid;

final class Ids
{
    public static function ulid(): string
    {
        return (string) new Ulid();
    }

    public static function isUlid(string $s): bool
    {
        return preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $s) === 1;
    }

    /** Segredo aleatório de 256 bits, em texto seguro para URL. */
    public static function secret(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes(max(1, $bytes))), '+/', '-_'), '=');
    }
}
