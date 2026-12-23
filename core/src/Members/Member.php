<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Pessoa cadastrada no site. Não tem relação com a equipe do painel, que fica em outra tabela. */
final readonly class Member
{
    /** @param array<string, mixed> $profile */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $email,
        public string $name,
        public string $status,
        public array $profile,
        public ?string $verifiedAt,
        public ?string $lastLoginAt,
        public string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        return new self(
            Data::int($r, 'id'), Data::str($r, 'public_id'), Data::str($r, 'email'), Data::str($r, 'name'), Data::str($r, 'status'), Json::map($r['profile'] ?? null),
            Data::strOrNull($r, 'email_verified_at'), Data::strOrNull($r, 'last_login_at'), Data::str($r, 'created_at'),
        );
    }
}
