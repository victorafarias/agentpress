<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Changesets;
use AgentPress\Content\Entries;
use AgentPress\Content\EntrySearch;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Content\StructuredData;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

final readonly class ContentTools implements ToolProvider
{
    public function __construct(private Changesets $changesets, private Entries $entries, private EntrySearch $search)
    {
    }

    public function tools(): array
    {
        $block = S::obj([
            'id' => S::str('Optional. Generated when missing; use it to patch the block later.', 40),
            'component' => S::str('Component handle, for example core/hero. See component_list.', 80),
            'props' => S::map('Fields of the component. See component_get.'),
            'by_param' => S::map('Optional. Other values of props according to a parameter of the address: {"param": "a", "cases": {"prayer": {"title": "..."}}}. props is what everyone else sees. Not for blocks that hold others.'),
            'keep_campaign' => S::bool('The links of this block to other sites carry the campaign parameters of the visit (utm_*, gclid, fbclid, ttclid).'),
            'style' => S::map('Optional look of this block only, from a fixed list: background (color or gradient), background_image (only core/layout and core/group: {"media", "overlay": {"color", "opacity"}, "position"}), padding, min_height, border, shadow, width, position (sticky, top_bar, floating), backdrop_blur (with top_bar), appear (with floating), changes for phone and tablet. See guide_read "layout".'),
            'children' => S::arr(S::map(), 'Blocks inside core/columns, core/group, core/layout or core/dialog.'),
        ], ['component'], '', true);
        $common = [
            'title' => S::str('', 200),
            'path' => S::str('Address, for example /about; the page opens at /about/. Default: type prefix + title. Use / for the home page.', 500),
            'blocks' => S::arr($block, 'Page body, in order. Replaces the whole body; to change part of it use content_patch_blocks.', 300),
            'fields' => S::map('Values of the custom fields of the type. See content_type_list.'),
            'terms' => S::map('Terms by taxonomy, for example {"category": ["news"]}. Create them with term_save.'),
            'seo' => S::obj(['title' => S::str('', 120), 'title_exact' => S::bool('True: the page title is exactly seo.title (or title), without the name of the site that seo.title_pattern adds. Default false.'), 'description' => S::str('One or two sentences for search results.', 320), 'image' => S::str('Image id for social cards.'),
                'social_title' => S::nullable(S::str('Title of the card when someone shares the page. Default: the title of the page for search engines.', 120)), 'social_description' => S::nullable(S::str('Text of the card when someone shares the page. Default: description.', 320)), 'noindex' => S::bool('True: search engines leave this page out of the results.'),
                'nofollow' => S::bool('True: search engines do not follow the links of this page.'), 'canonical' => S::nullable(S::str('Only when the official address of this content is another one: https://... or a path of this site. Default: the address of the page itself.', 500)),
                'structured_data' => ['type' => ['array', 'null']] + S::arr(S::map(), 'JSON-LD of schema.org for this page: a list of objects with "@type" one of ' . implode(', ', StructuredData::TYPES) . '. Plain text only, no HTML. Replaces the whole list; [] clears it. To change one value, use structured_data_edits of content_update. The site already writes WebPage, BreadcrumbList and the FAQPage of core/faq blocks.'),
                'emit_schema_on_noindex' => S::bool('True: keep the structured data even with noindex.')]),
            'visibility' => S::enum(['public', 'members'], 'members: only signed-in members can read it. The title and address stay visible to everyone, and the page never appears in lists, search or feeds.'),
            'groups' => S::arr(S::str(), 'Member group slugs allowed to read it (create them with member_group_save). Empty with visibility members: any member.'),
            'parent' => S::nullable(S::str('Entry id of the parent page.')),
            'template' => S::nullable(S::str('Name of a template from template_save.', 60)),
            'theme_variant' => S::nullable(S::str('Color scheme of this page only: the name of a variant created with theme_update, for example dark. Null: the site colors.', 30)),
            'page_style' => S::map('Look of this page only: {"background": color or {"from", "to", "angle"}, "text": color, "width": narrow, normal or wide, "spacing": compact, normal or airy, "top_space": none, small, normal, large or xlarge, the space above the content, "header_position": static, sticky or fixed}. What is not here follows the template and then the site. Colors are names of the theme or #rrggbb. Replaces the whole object; {} clears it.'),
            'hide_header' => S::bool('True: this page has no site header and menu. For landing pages.'),
            'hide_footer' => S::bool('True: this page has no site footer. For landing pages.'),
            'canvas_mode' => S::bool('True: no header, no footer and no margins of the theme. The blocks touch the edges of the screen and each other, each one full width unless it has its own width. For landing pages and application screens.'),
            'published_at' => S::nullable(S::str('Date shown on the entry: YYYY-MM-DD or YYYY-MM-DDTHH:MM.', 40)),
        ];
        $written = S::obj(['entry_id' => S::str(), 'changeset_id' => S::str(), 'revision' => S::str(), 'path' => S::str()], ['entry_id', 'changeset_id'], '', true);
        $base = S::str('The revision you read with content_get. The call is refused if the entry changed on the site since. Optional, except for structured_data_edits.', 26);

        return [
            new Tool(
                'content_search',
                'content:read',
                'Find entries by text, type, field, term or status. Returns summaries with the filterable fields and, for a text query, the passage that matched; read one in full with content_get.',
                S::obj([
                    'query' => S::str('Words to look for in title and text.', 200), 'type' => S::str('Content type handle. Required to use filters.', 40),
                    'status' => S::enum(['published', 'draft', 'scheduled', 'unpublished', 'all'], 'Default: all.'),
                    'filters' => S::map('By filterable field: {"capacity": {"min": 2}, "view": "valley", "beds": [1, 2]}.'),
                    'terms' => S::map('By taxonomy: {"category": ["news"]}.'), 'parent' => S::str('Entry id.'),
                    'sort' => S::obj(['by' => S::str('title, path, published_at, updated_at or a filterable field.', 40), 'direction' => S::enum(['asc', 'desc'])], ['by']),
                    'limit' => S::int('Default 20.', 1, 100), 'offset' => S::int('', 0),
                ]),
                $this->find(...),
                output: S::obj(['entries' => S::arr(S::map()), 'total' => S::int()], ['entries', 'total'], '', true),
            ),
            new Tool(
                'content_get',
                'content:read',
                'Read one entry in full: fields, blocks with their ids, SEO. Give changeset_id to see it as edited there.',
                S::obj(['entry_id' => S::id('Entry id.'), 'path' => S::str('Alternative to entry_id: the address, for example /about.', 500), 'changeset_id' => S::id('Optional.')]),
                function (array $a): array {
                    $c = Data::str($a, 'changeset_id') === '' ? null : $this->changesets->find(Data::str($a, 'changeset_id'));
                    $o = $this->pick($a);
                    $r = $this->entries->read($o, $c);
                    $d = $this->entries->describe($o, $r);
                    unset($d['id']);

                    return ['entry_id' => $o->publicId] + $d + ($r->operation === 'upsert' ? [] : ['pending' => $r->operation]);
                },
                output: S::obj(['entry_id' => S::str(), 'type' => S::str(), 'title' => S::str(), 'path' => S::str(), 'revision' => S::str(), 'blocks' => S::arr(S::map())], ['entry_id'], '', true),
            ),
            new Tool(
                'content_create',
                'content:write',
                'Prepare a new page, post or item of a custom type inside a changeset. Its address is reserved right away; it goes live with changeset_publish.',
                S::obj(['changeset_id' => S::changeset(), 'type' => S::str('page, post or a custom type.', 40)] + $common, ['changeset_id', 'type', 'title']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $x->target('entry', null, $c->id);

                    return $this->done($this->entries->create($c, $a), $c->publicId, $x, $c->id);
                },
                write: true,
                output: $written,
            ),
            new Tool(
                'content_update',
                'content:write',
                'Change an entry inside a changeset. Send only what changes; fields, terms and seo are merged, and null clears a field. Changing path creates a redirect from the old address.',
                S::obj(['changeset_id' => S::changeset(), 'entry_id' => S::id('Entry id.'), 'base_revision' => $base] + $common + ['structured_data_edits' => S::arr(S::obj(['path' => S::str('For example offers.0.price. With more than one item in seo.structured_data, start with its number: 1.offers.0.price.', 300), 'value' => S::any('New value. Null removes it. The number after the last one adds to a list.')], ['path', 'value']), 'Change values of seo.structured_data without sending the rest, in order; all of them or none. Needs base_revision.', 50)], ['changeset_id', 'entry_id']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $o = $this->entries->object(Data::str($a, 'entry_id'));
                    $x->target('entry', $o->publicId, $c->id);

                    return $this->done($this->entries->update($c, $o, $a), $c->publicId, $x, $c->id);
                },
                write: true,
                output: $written,
            ),
            new Tool(
                'content_patch_blocks',
                'content:write',
                'Edit parts of the page body without resending it. All operations apply or none does. Ops: '
                . 'set {block, path: "props.title", "style.padding", "by_param.cases.x.title" or "keep_campaign", value}; unset {block, path}; insert {block: {component, props}, after|before|into: "id"} (no position: at the end; at: "start" for the beginning); move {block, after|before|into}; replace {block, with}; remove {block}.',
                S::obj(['changeset_id' => S::changeset(), 'entry_id' => S::id('Entry id.'), 'base_revision' => $base, 'ops' => ['minItems' => 1] + S::arr(S::obj([
                    'op' => S::enum(['set', 'unset', 'insert', 'move', 'replace', 'remove']), 'block' => S::any('Block id; for insert, the new block.'), 'path' => S::str('', 200), 'value' => S::any('New value.'),
                    'with' => S::map('New block, for replace.'), 'after' => S::str('', 40), 'before' => S::str('', 40), 'into' => S::str('Container block id.', 40), 'at' => S::enum(['start', 'end']),
                ], ['op']), '', 100)], ['changeset_id', 'entry_id', 'ops']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $o = $this->entries->object(Data::str($a, 'entry_id'));
                    $x->target('entry', $o->publicId, $c->id);
                    [$o, $r] = $this->entries->patchBlocks($c, $o, Data::maps($a, 'ops'), Data::strOrNull($a, 'base_revision'));

                    return $this->done([$o, $r], $c->publicId, $x, $c->id) + ['blocks' => array_map(static fn (array $b): array => ['id' => $b['id'], 'component' => $b['component']], Data::maps($r->payload, 'blocks'))];
                },
                write: true,
                output: $written,
            ),
            new Tool(
                'content_trash',
                'content:write',
                'Take an entry off the site when the changeset is published: trash removes it and frees its address; unpublish hides it and keeps the address. Both can be undone with changeset_revert.',
                S::obj(['changeset_id' => S::changeset(), 'entry_id' => S::id('Entry id.'), 'mode' => S::enum(['trash', 'unpublish'], 'Default: trash.')], ['changeset_id', 'entry_id']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $o = $this->entries->object(Data::str($a, 'entry_id'));
                    $x->target('entry', $o->publicId, $c->id);

                    return ['entry_id' => $o->publicId, 'changeset_id' => $c->publicId, 'operation' => $this->entries->remove($c, $o, Data::str($a, 'mode', 'trash'))];
                },
                write: true,
                destructive: true,
                output: $written,
            ),
        ];
    }

    /** @param array<string, mixed> $a */
    private function pick(array $a): StoredObject
    {
        if (Data::str($a, 'entry_id') !== '') {
            return $this->entries->object(Data::str($a, 'entry_id'));
        }
        $path = Data::str($a, 'path');

        return $path === '' ? throw new ToolError('entry_or_path') : ($this->entries->byPath($path) ?? throw new ToolError('entry_not_found', ['id' => $path]));
    }

    /**
     * @param array{StoredObject, Revision} $r
     *
     * @return array<string, mixed>
     */
    private function done(array $r, string $changeset, ToolContext $x, int $changesetId): array
    {
        [$o, $rev] = $r;
        $x->target('entry', $o->publicId, $changesetId);

        return ['entry_id' => $o->publicId, 'changeset_id' => $changeset, 'revision' => $rev->publicId, 'title' => Data::str($rev->payload, 'title'), 'path' => Data::str($rev->payload, 'path')]
            + (($warnings = $this->entries->warnings($rev->payload)) === [] ? [] : ['warnings' => $warnings]);
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    private function find(array $a): array
    {
        $limit = Data::int($a, 'limit', 20);
        $offset = Data::int($a, 'offset');
        $s = Data::str($a, 'status', 'all');
        $r = $this->search->find(['statuses' => $s === 'all' ? EntrySearch::STATUSES : [$s]] + $a, $limit, $offset);
        $ids = array_map(static fn (array $e): int => Data::int($e, 'id'), $r['rows']);
        $fields = $this->search->indexed($ids);
        $found = $this->search->snippets($ids, Data::str($a, 'query'));
        $rows = array_map(static fn (array $e): array => array_filter([
            'entry_id' => $e['public_id'], 'type' => $e['type_handle'], 'title' => $e['title'], 'path' => $e['path'], 'status' => $e['status'], 'visibility' => $e['visibility'] === 'members' ? 'members' : null,
            'published_at' => Clock::iso($e['published_at']), 'updated_at' => Clock::iso($e['updated_at']), 'fields' => $fields[Data::int($e, 'id')] ?? null, 'match' => $found[Data::int($e, 'id')] ?? null,
        ], static fn (mixed $v): bool => $v !== null), $r['rows']);

        return ['entries' => $rows, 'total' => $r['total']] + ($offset + count($rows) < $r['total'] && $rows !== [] ? ['next_offset' => $offset + count($rows)] : []);
    }
}
