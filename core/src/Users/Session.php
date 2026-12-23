<?php

declare(strict_types=1);

namespace AgentPress\Users;

use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/** Sessão aberta. $realm separa equipe (panel) de membros do site (member). */
final readonly class Session
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public string $idHash,
        public string $realm,
        public int $subjectId,
        public array $data,
        public ?string $reauthAt,
        public string $createdAt,
    ) {
    }

    /** Senha conferida, mas falta o código de verificação. */
    public function pending(): bool
    {
        return Data::bool($this->data, 'pending');
    }

    /** Confirmou a senha nos últimos 10 minutos. */
    public function sudo(): bool
    {
        return $this->reauthAt !== null && Clock::parse($this->reauthAt)->getTimestamp() > Clock::now()->getTimestamp() - 600;
    }

    /** Confirmou também o código de verificação nesse intervalo. */
    public function sudo2fa(): bool
    {
        return $this->sudo() && Data::int($this->data, 'reauth_2fa') > Clock::now()->getTimestamp() - 600;
    }
}
