<?php

declare(strict_types=1);

namespace AgentPress\Users;

use AgentPress\Support\Data;

final readonly class User
{
    private const RANK = ['viewer' => 1, 'admin' => 2, 'owner' => 3];

    public function __construct(
        public int $id,
        public string $publicId,
        public string $email,
        public string $name,
        public string $role,
        public string $locale,
        public bool $has2fa,
        public string $status,
        public ?string $lastLoginAt,
        public string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        return new self(
            Data::int($r, 'id'), Data::str($r, 'public_id'), Data::str($r, 'email'), Data::str($r, 'name'), Data::str($r, 'role'),
            Data::str($r, 'locale'), Data::strOrNull($r, 'totp_enabled_at') !== null, Data::str($r, 'status'), Data::strOrNull($r, 'last_login_at'), Data::str($r, 'created_at'),
        );
    }

    public function atLeast(string $role): bool
    {
        return (self::RANK[$this->role] ?? 0) >= (self::RANK[$role] ?? 99);
    }
}
