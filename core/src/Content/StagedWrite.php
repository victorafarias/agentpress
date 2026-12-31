<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Linha de ap_staged_writes: o que valia quando a mudança foi preparada e o que passa a valer. Nulo é "não existe". */
final readonly class StagedWrite
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function __construct(public string $kind, public string $handle, public ?array $before, public ?array $after)
    {
    }

    /** @param array<string, mixed> $r */
    public static function from(array $r): self
    {
        $value = static fn (string $k): ?array => ($r[$k] ?? null) === null ? null : Json::map($r[$k]);

        return new self(Data::str($r, 'kind'), Data::str($r, 'handle'), $value('before_value'), $value('after_value'));
    }
}
