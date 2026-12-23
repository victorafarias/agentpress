<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Support\Data;
use AgentPress\Support\Json;

final readonly class Revision
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $objectId,
        public int $changesetId,
        public ?int $base,
        public int $number,
        /** upsert, unpublish ou trash */
        public string $operation,
        public array $payload,
        public string $updatedAt,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        return new self(
            Data::int($r, 'id'),
            Data::str($r, 'public_id'),
            Data::int($r, 'object_id'),
            Data::int($r, 'changeset_id'),
            Data::intOrNull($r, 'base_revision_id'),
            Data::int($r, 'number'),
            Data::str($r, 'operation'),
            Json::map($r['payload'] ?? null),
            Data::str($r, 'updated_at'),
        );
    }
}
