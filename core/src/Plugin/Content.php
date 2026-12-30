<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Content\EntrySearch;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Types;
use AgentPress\Kernel\Config;
use AgentPress\Support\Data;

/** Leitura do conteúdo publicado e público. */
final readonly class Content
{
    /** @internal */
    public function __construct(private EntrySearch $search, private ObjectStore $store, private Config $config)
    {
    }

    /**
     * @param array<string, mixed> $filters campo => valor
     *
     * @return list<array{id: string, type: string, title: string, path: string, url: string, fields: array<string, mixed>}>
     */
    public function find(string $type, int $limit = 50, array $filters = []): array
    {
        $out = [];
        foreach ($this->search->find(['type' => $type, 'filters' => $filters, 'visibility' => 'public'], max(1, min(200, $limit)), 0, false)['rows'] as $r) {
            $e = $this->entry(Data::str($r, 'public_id'));
            if ($e !== null) {
                $out[] = $e;
            }
        }

        return $out;
    }

    /** @return array{id: string, type: string, title: string, path: string, url: string, fields: array<string, mixed>}|null */
    public function entry(string $id): ?array
    {
        $o = $this->store->find($id);
        $r = $o === null || $o->kind !== 'entry' ? null : $this->store->visible($o);
        if ($r === null || $r->operation !== 'upsert' || Data::str($r->payload, 'visibility') === 'members') {
            return null;
        }
        $path = Data::str($r->payload, 'path');

        return ['id' => $id, 'type' => Data::str($r->payload, 'type'), 'title' => Data::str($r->payload, 'title'), 'path' => $path, 'url' => Types::hasPage($this->store->get('content_type', Data::str($r->payload, 'type')) ?? []) ? $this->config->page($path) : '', 'fields' => Data::map($r->payload, 'fields')];
    }
}
