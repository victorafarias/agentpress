<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;
use AgentPress\Support\Data;

final readonly class Changeset
{
    public function __construct(
        public int $id,
        public string $publicId,
        public string $title,
        public string $reason,
        /** open, published, reverted ou discarded */
        public string $status,
        public ?int $revertsId,
        public string $actorType,
        public ?int $actorId,
        public ?string $publishAt,
        public ?string $publishedAt,
        public string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        return new self(
            Data::int($r, 'id'),
            Data::str($r, 'public_id'),
            Data::str($r, 'title'),
            Data::str($r, 'reason'),
            Data::str($r, 'status'),
            Data::intOrNull($r, 'reverts_id'),
            Data::str($r, 'actor_type'),
            Data::intOrNull($r, 'actor_id'),
            Data::strOrNull($r, 'publish_at'),
            Data::strOrNull($r, 'published_at'),
            Data::str($r, 'created_at'),
        );
    }

    public function actor(): Actor
    {
        return new Actor($this->actorType, $this->actorId);
    }
}
