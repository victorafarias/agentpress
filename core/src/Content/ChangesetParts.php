<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\Actor;
use AgentPress\Plugins\PluginChanges;

/** Tudo que entra em um pacote além dos objetos com versões, na ordem em que vai ao ar. */
final readonly class ChangesetParts implements ChangesetExtensions
{
    /** @var list<ChangesetExtensions> */
    private array $parts;

    public function __construct(SiteChanges $site, PluginChanges $plugins)
    {
        $this->parts = [$site, $plugins];
    }

    public function has(Changeset $c): bool
    {
        foreach ($this->parts as $p) {
            if ($p->has($c)) {
                return true;
            }
        }

        return false;
    }

    public function scopes(Changeset $c): array
    {
        return array_merge(...array_map(static fn (ChangesetExtensions $p): array => $p->scopes($c), $this->parts));
    }

    public function describe(Changeset $c, bool $full = false): array
    {
        return array_merge(...array_map(static fn (ChangesetExtensions $p): array => $p->describe($c, $full), $this->parts));
    }

    public function conflicts(Changeset $c): array
    {
        return array_merge(...array_map(static fn (ChangesetExtensions $p): array => $p->conflicts($c), $this->parts));
    }

    public function prepare(Changeset $c, Actor $by): void
    {
        foreach ($this->parts as $p) {
            $p->prepare($c, $by);
        }
    }

    public function begin(Changeset $c, Actor $by): void
    {
        foreach ($this->parts as $p) {
            $p->begin($c, $by);
        }
    }

    public function commit(Changeset $c, Actor $by): void
    {
        foreach ($this->parts as $p) {
            $p->commit($c, $by);
        }
    }

    public function abort(Changeset $c): void
    {
        foreach ($this->parts as $p) {
            $p->abort($c);
        }
    }

    public function revert(Changeset $c, Changeset $back, Actor $by): void
    {
        foreach ($this->parts as $p) {
            $p->revert($c, $back, $by);
        }
    }

    public function discard(Changeset $c): void
    {
        foreach ($this->parts as $p) {
            $p->discard($c);
        }
    }

    public function preview(Changeset $c): void
    {
        foreach ($this->parts as $p) {
            $p->preview($c);
        }
    }
}
