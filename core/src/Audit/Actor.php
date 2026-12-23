<?php

declare(strict_types=1);

namespace AgentPress\Audit;

/** Quem faz a ação. */
final readonly class Actor
{
    public function __construct(
        /** user, agent, plugin, system ou anonymous */
        public string $type,
        public ?int $id = null,
        public ?int $tokenId = null,
        public string $name = '',
    ) {
    }

    public static function system(): self
    {
        return new self('system');
    }

    public static function anonymous(): self
    {
        return new self('anonymous');
    }

    public static function user(int $id, string $name = ''): self
    {
        return new self('user', $id, null, $name);
    }
}
