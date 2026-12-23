<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Support\Data;

/** Linha de ap_objects. A versão no ar é só o ponteiro publishedRevision. */
final readonly class StoredObject
{
    public function __construct(
        public int $id,
        public string $publicId,
        public string $kind,
        public ?string $handle,
        public ?int $publishedRevision,
        public bool $trashed,
    ) {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        return new self(Data::int($r, 'id'), Data::str($r, 'public_id'), Data::str($r, 'kind'), Data::strOrNull($r, 'handle'), Data::intOrNull($r, 'published_revision_id'), ($r['trashed_at'] ?? null) !== null);
    }
}
