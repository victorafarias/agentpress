<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Mcp\ToolError;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Menus. Um item aponta para uma entrada (e acompanha a troca de endereço dela) ou para um endereço. */
final readonly class Menus
{
    public function __construct(private ObjectStore $store, private Changesets $changesets)
    {
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{StoredObject, Revision}
     */
    public function save(Changeset $c, string $handle, string $label, array $items): array
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $handle) !== 1) {
            throw new ToolError('invalid_handle', ['handle' => $handle]);
        }

        return $this->store->with($c->id, function () use ($c, $handle, $label, $items): array {
            $problems = [];
            $clean = $this->items($items, 1, 'items', $problems);
            if ($problems !== []) {
                throw new ToolError('invalid_menu', ['menu' => $handle], ['problems' => array_slice($problems, 0, 10)]);
            }
            $o = $this->store->ensure('menu', $handle);

            return [$o, $this->changesets->stage($c, $o, ['name' => Text::clean($label === '' ? $handle : $label, 80), 'items' => $clean])];
        });
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $problems
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $items, int $depth, string $at, array &$problems): array
    {
        $out = [];
        foreach ($items as $i => $it) {
            $where = "$at.$i";
            $label = Text::clean(Data::str($it, 'label'), 80);
            $entry = Data::str($it, 'entry_id');
            $href = trim(Data::str($it, 'href'));
            $o = $entry === '' ? null : $this->store->find($entry);
            if ($entry !== '' && ($o === null || $o->kind !== 'entry')) {
                $problems[] = ['field' => "$where.entry_id", 'problem' => 'no entry with this id'];
            }
            if ($entry === '' && ($href === '' || !HtmlCleaner::safeLink($href))) {
                $problems[] = ['field' => $where, 'problem' => 'give entry_id or href (https://, /, #, mailto: or tel:)'];
            }
            if ($label === '' && $entry === '') {
                $problems[] = ['field' => "$where.label", 'problem' => 'required when the item has no entry_id'];
            }
            $kids = Data::maps($it, 'children');
            if ($kids !== [] && $depth >= 2) {
                $problems[] = ['field' => "$where.children", 'problem' => 'menus have up to 2 levels'];
                $kids = [];
            }
            $out[] = array_filter(['label' => $label, 'entry' => $entry, 'href' => $entry === '' ? $href : '', 'children' => $this->items($kids, $depth + 1, "$where.children", $problems)], static fn (mixed $v): bool => $v !== '' && $v !== []);
        }

        return $out;
    }

    /**
     * Itens prontos para exibir. Some da lista o que aponta para entrada fora do ar ou sem página própria.
     *
     * @return list<array{label: string, href: string, entry: string, children: list<array<string, mixed>>}>
     */
    public function resolve(string $handle): array
    {
        $m = $this->store->get('menu', $handle);

        return $m === null ? [] : $this->visible(Data::maps($m, 'items'));
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array{label: string, href: string, entry: string, children: list<array<string, mixed>>}>
     */
    private function visible(array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            $label = Data::str($it, 'label');
            $href = Data::str($it, 'href');
            $entry = Data::str($it, 'entry');
            if ($entry !== '') {
                $o = $this->store->find($entry);
                $r = $o === null ? null : $this->store->visible($o);
                if ($r === null || $r->operation !== 'upsert') {
                    continue;
                }
                if (!Types::hasPage($this->store->get('content_type', Data::str($r->payload, 'type')) ?? [])) {
                    continue;
                }
                $label = $label === '' ? Data::str($r->payload, 'title') : $label;
                $href = Data::str($r->payload, 'path');
            }
            $out[] = ['label' => $label, 'href' => $href, 'entry' => $entry, 'children' => $this->visible(Data::maps($it, 'children'))];
        }

        return $out;
    }
}
