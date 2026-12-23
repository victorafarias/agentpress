<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;

/**
 * O que entra em um pacote sem ser um objeto do banco. Hoje, versões de plugins:
 * prepare() ensaia antes da transação, commit() troca o ponteiro dentro dela.
 */
class ChangesetExtensions
{
    public function has(Changeset $c): bool
    {
        return false;
    }

    /** @return list<array<string, mixed>> */
    public function describe(Changeset $c): array
    {
        return [];
    }

    public function prepare(Changeset $c, Actor $by): void
    {
    }

    public function commit(Changeset $c, Actor $by): void
    {
    }

    public function abort(Changeset $c): void
    {
    }

    public function revert(Changeset $c, Changeset $back, Actor $by): void
    {
    }

    public function discard(Changeset $c): void
    {
    }
}
