<?php

declare(strict_types=1);

namespace AgentPress\Security;

/** Argon2id quando o PHP oferece; bcrypt se não. */
final class Passwords
{
    public const MIN = 10;

    /** Hashes de uma senha qualquer, com os mesmos custos de hash(). */
    private const DUMMY = '$argon2id$v=19$m=19456,t=2,p=1$c1VTNXFFS2g4TDBUTGsxag$kIRx74sjIr850/QFpymZOB9Bq0Pdaq7vb9DmRZDCl2s';

    private const DUMMY_BCRYPT = '$2y$12$cclbGr2Gm5ALDzlOmAMd3.DAUbGUtIz3tlKDdKrW34FXFoIYx7Mfq';

    public static function hash(#[\SensitiveParameter] string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]);
        }

        // bcrypt ignora o que passa de 72 bytes: o hash prévio mantém senhas longas inteiras.
        return password_hash(base64_encode(hash('sha384', $password, true)), PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verify(#[\SensitiveParameter] string $password, string $hash): bool
    {
        return str_starts_with($hash, '$2y$')
            ? password_verify(base64_encode(hash('sha384', $password, true)), $hash)
            : password_verify($password, $hash);
    }

    /** Mesmo tempo de uma conferência real, para não revelar que o e-mail não existe. */
    public static function burn(#[\SensitiveParameter] string $password): void
    {
        // Pronto de antemão: calcular o hash aqui dobraria o tempo e denunciaria a conta que não existe.
        self::verify($password, defined('PASSWORD_ARGON2ID') ? self::DUMMY : self::DUMMY_BCRYPT);
    }

    /** Devolve a chave de tradução do problema, ou null se a senha serve. */
    public static function problem(#[\SensitiveParameter] string $password, string $email = ''): ?string
    {
        if (mb_strlen($password) < self::MIN) {
            return 'password.short';
        }
        if (strlen($password) > 1000) {
            return 'password.long';
        }
        $l = mb_strtolower($password);
        $user = explode('@', mb_strtolower($email))[0];
        $common = ['1234567890', '0123456789', 'senha12345', 'password12', 'password123', 'qwertyuiop', 'agentpress', 'administrador', 'administrator'];
        if (in_array($l, $common, true) || preg_match('/^(.)\1+$/uD', $l) === 1 || ($user !== '' && strlen($user) > 3 && $l === $user)) {
            return 'password.common';
        }

        return null;
    }
}
