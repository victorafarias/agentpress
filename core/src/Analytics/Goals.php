<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Metas: o que o dono do site quer que a pessoa faça. São versionadas como o resto do conteúdo. */
final readonly class Goals
{
    public const KINDS = ['visit', 'click', 'event'];

    public function __construct(private ObjectStore $store, private Changesets $changesets)
    {
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array{StoredObject, Revision}
     */
    public function save(Changeset $c, string $handle, array $a): array
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $handle) !== 1) {
            throw new ToolError('invalid_handle', ['handle' => $handle]);
        }
        $kind = Data::str($a, 'kind');
        $match = trim(Data::str($a, 'match'));
        $ok = match ($kind) {
            'visit' => preg_match('#^/[^\s?\#]*$#D', $match) === 1,
            'click' => preg_match('#^(https://|http://|tel:|mailto:|sms:|/media/)\S*$#D', $match) === 1,
            'event' => preg_match('/^[a-z][a-z0-9_-]*(:[a-z0-9_*-]+)?\*?$/D', $match) === 1,
            default => false,
        };
        if (!$ok) {
            throw new ToolError('invalid_goal', ['match' => $match, 'kind' => $kind]);
        }

        // Escrito como o endereço público, com a barra no fim, é a mesma página.
        $match = $kind === 'visit' ? (rtrim($match, '/') ?: '/') : $match;

        return $this->store->with($c->id, function () use ($c, $handle, $a, $kind, $match): array {
            $o = $this->store->ensure('goal', $handle);
            $p = ['name' => Text::clean(Data::str($a, 'label', $handle), 80), 'kind' => $kind, 'match' => mb_substr($match, 0, 200), 'value' => is_numeric($a['value'] ?? null) ? round((float) $a['value'], 2) : null,
                'count' => Data::str($a, 'count', $kind === 'event' ? 'each' : 'session')];

            return [$o, $this->changesets->stage($c, $o, $p)];
        });
    }

    public function remove(Changeset $c, string $handle): StoredObject
    {
        $o = $this->store->byHandle('goal', $handle);
        if ($o === null) {
            throw new ToolError('goal_not_found', ['handle' => $handle], ['available' => array_keys($this->store->all('goal'))]);
        }
        $this->changesets->stage($c, $o, $this->store->visible($o)->payload ?? [], 'trash');

        return $o;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return $this->store->all('goal');
    }

    /** @return array<string, string> identificador => nome mostrado */
    public function names(): array
    {
        return array_map(static fn (array $g): string => Data::str($g, 'name'), $this->all());
    }

    /**
     * Metas atingidas por este acontecimento.
     *
     * @return list<array{handle: string, value: float|null, once: bool}>
     */
    public function hit(string $kind, string $what): array
    {
        $out = [];
        foreach ($this->all() as $handle => $g) {
            if (Data::str($g, 'kind') === $kind && self::matches(Data::str($g, 'match'), $what)) {
                $out[] = ['handle' => (string) $handle, 'value' => is_numeric($g['value'] ?? null) ? (float) $g['value'] : null, 'once' => Data::str($g, 'count', 'session') === 'session'];
            }
        }

        return $out;
    }

    public static function matches(string $pattern, string $what): bool
    {
        return preg_match('#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#iuD', $what) === 1;
    }
}
