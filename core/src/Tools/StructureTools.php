<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Changesets;
use AgentPress\Content\Menus;
use AgentPress\Content\Redirects;
use AgentPress\Content\Terms;
use AgentPress\Content\TypeEditor;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Http\Device;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;

final readonly class StructureTools implements ToolProvider
{
    public function __construct(
        private Changesets $changesets,
        private Types $types,
        private TypeEditor $editor,
        private Menus $menus,
        private Terms $terms,
        private Redirects $redirects,
        private PageCache $cache,
        private Db $db,
    ) {
    }

    public function tools(): array
    {
        $item = S::obj(['label' => S::str('Default: the entry title.', 80), 'entry_id' => S::str('Preferred: the link follows the entry if its address changes.', 26), 'href' => S::str('Address, when it is not an entry.', 500), 'children' => S::arr(S::map(), 'Second level, same format.')]);

        return [
            new Tool('content_type_list', 'content:read', 'List content types with their fields, taxonomies and number of entries.', S::obj(['type' => S::str('Only this one.', 40)]), function (array $a): array {
                $out = [];
                foreach (Data::str($a, 'type') === '' ? $this->types->all() : [Data::str($a, 'type') => $this->types->get(Data::str($a, 'type'))] as $h => $t) {
                    $out[] = array_filter(array_intersect_key($t, array_flip(['handle', 'label', 'label_plural', 'description', 'path_prefix', 'archive_path', 'public_page', 'redirect_to', 'sort', 'taxonomies', 'fields'])), static fn (mixed $v): bool => $v !== '' && $v !== [])
                        + ['core' => $this->types->isCore($h), 'entries' => $this->db->int("SELECT COUNT(*) FROM {entries} WHERE type_handle = ? AND status = 'published'", [$h])];
                }

                return ['types' => $out];
            }, output: S::obj(['types' => S::arr(S::map())], ['types'])),
            new Tool(
                'content_type_save',
                'content:write',
                'Create or change a content type (for example room, project, event). Items get a page and the type gets a list page automatically. If entries exist and the change would lose or invalidate data, the answer shows the impact and nothing is saved until you send accept_impact.',
                S::obj([
                    'changeset_id' => S::changeset(), 'handle' => S::str('Lowercase, for example room. Cannot change later.', 40), 'label' => S::str('Singular name.', 80), 'label_plural' => S::str('Plural name.', 80), 'description' => S::str('', 500),
                    'path_prefix' => S::str('Start of the address of each item, for example /rooms. Default: from the plural name.', 200), 'archive' => S::bool('Automatic list page. Default true.'), 'archive_path' => S::str('Default: path_prefix.', 200),
                    'public_page' => S::bool('Default true: each item has a page. False: for data that only shows inside other pages, such as plans or testimonials. The address of the item answers 404, or goes to redirect_to, and the item leaves the list page, the sitemap and the site search. entries() and entry() still return it.'),
                    'redirect_to' => S::str('Only with public_page false: where the address of each item leads, for example /plans or /plans#prices.', 2000),
                    'schema_org' => S::str('schema.org type of each item, for example HotelRoom, Event, Product.', 40),
                    'sort' => S::obj(['by' => S::str('title, published_at, updated_at or a filterable field.', 40), 'direction' => S::enum(['asc', 'desc'])], ['by']),
                    'fields' => S::arr(S::obj([
                        'name' => S::str('Lowercase, for example daily_rate.', 40), 'type' => S::enum(Types::FIELD_TYPES), 'label' => S::str('', 80), 'required' => S::bool(), 'filterable' => S::bool('Can be used in filters and sorting.'), 'multiple' => S::bool('Accepts a list.'),
                        'options' => S::arr(S::str(), 'For select.'), 'to' => S::str('For relation: target type.', 40), 'unit' => S::str('For number, for example R$ or m².', 20), 'decimals' => S::int('', 0, 6), 'min' => S::num(), 'max' => S::num(), 'help' => S::str('', 300),
                        'show_on_page' => S::bool('Default true. False: an internal value. The site never shows it on its own (page, lists, search, social cards); the panel edits it, and a template reads it with entry.fields.<name>.'),
                    ], ['name', 'type']), 'Complete list of fields. Send all of them: a missing field is removed.', 60),
                    'taxonomies' => S::arr(S::any('Handle, or {handle, label}.'), 'For example ["season"].', 10),
                    'accept_impact' => S::bool('Confirm after reading the impact.'),
                ], ['changeset_id', 'handle']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $x->target('content_type', null, $c->id);
                    $r = $this->editor->save($c, $a, Data::bool($a, 'accept_impact'));

                    return ['type' => $r['type']['handle'], 'changeset_id' => $c->publicId, 'path_prefix' => $r['type']['path_prefix'], 'archive_path' => $r['type']['archive_path'], 'impact' => $r['impact']]
                        + array_intersect_key($r['type'], ['public_page' => 1, 'redirect_to' => 1]);
                },
                write: true,
                output: S::obj(['type' => S::str(), 'changeset_id' => S::str(), 'impact' => S::map()], ['type', 'changeset_id'], '', true),
            ),
            new Tool(
                'term_save',
                'content:write',
                'Create or rename a term of a taxonomy (category, tag or one from a custom type). With changeset_id it waits for changeset_publish, and the items of the same changeset can already use it; without it, it is live right away.',
                S::obj(['changeset_id' => Timing::param(), 'taxonomy' => S::str('For example category.', 40), 'name' => S::str('', 160), 'slug' => S::str('Default: from the name.', 160), 'term_id' => S::id('To change an existing term.'), 'parent' => S::str('Slug or id of the parent term.', 160)], ['taxonomy', 'name']),
                function (array $a, ToolContext $x): array {
                    $c = Timing::changeset($this->changesets, $a);
                    $r = $this->terms->save(Data::str($a, 'taxonomy'), Data::str($a, 'name'), Data::str($a, 'slug'), Data::strOrNull($a, 'term_id'), Data::strOrNull($a, 'parent'), $c);
                    $x->target('term', Data::str($r, 'id'), $c?->id);
                    if ($c === null) {
                        $this->db->afterCommit(fn () => $this->cache->clear());
                    }

                    return $r + Timing::answer($c);
                },
                write: true,
                output: S::obj(['id' => S::str(), 'slug' => S::str()], ['id', 'slug'], '', true),
            ),
            new Tool(
                'menu_save',
                'content:write',
                'Create or replace a menu inside a changeset. The theme shows "principal" in the header and "rodape" in the footer (change it in settings site.header_menu and site.footer_menu).',
                S::obj(['changeset_id' => S::changeset(), 'handle' => S::str('For example principal.', 40), 'label' => S::str('', 80), 'items' => S::arr($item, 'Complete list, in order.', 60)], ['changeset_id', 'handle', 'items']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    [$o, $r] = $this->menus->save($c, Data::str($a, 'handle'), Data::str($a, 'label'), Data::maps($a, 'items'));
                    $x->target('menu', $o->publicId, $c->id);

                    return ['menu' => (string) $o->handle, 'changeset_id' => $c->publicId, 'items' => count(Data::list($r->payload, 'items'))];
                },
                write: true,
                output: S::obj(['menu' => S::str(), 'changeset_id' => S::str(), 'items' => S::int()], ['menu']),
            ),
            new Tool(
                'redirect_save',
                'settings:write',
                'Send visitors from one address to another, for everyone or by device. Replaces the whole redirect of that address. With changeset_id it waits for changeset_publish; without it, it is live right away. The old address never enters the browser history, so there is nothing to replace: that option belongs to the core/redirect block. Address changes made with content_update already create theirs.',
                S::obj([
                    'changeset_id' => Timing::param(),
                    'from' => S::str('Old address, for example /old-page.', 500), 'to' => S::str('New address, /path or https://. With rules, it is for the devices no rule takes; leave it empty to show them the page published at from. Without rules, empty removes the redirect.', 2000),
                    'permanent' => S::bool('Default true (301); with rules, false (302).'), 'preserve_query' => S::bool('Default true: the parameters of the visited address, such as utm_source, fbclid and gclid, go along. The ones "to" already has are kept.'),
                    'param_map' => S::map('Parameters of the destination built from the ones of the visit, URL-encoded by the system: {"referrer": "oppref={oppref}"} sends &referrer=oppref%3DXYZ to Google Play. {name} is a parameter of the visit; without it, that parameter is not sent. Goes along with preserve_query.'),
                    'rules' => S::arr(S::obj([
                        'match' => S::obj(['device' => S::enum(Device::MATCHES, 'mobile: any phone, android and ios included. A recent iPad says it is a Mac and counts as desktop.')], ['device']),
                        'to' => S::str('/path or https://.', 2000), 'status' => ['type' => 'integer', 'enum' => [302, 303, 307], 'description' => 'Default 302.'],
                        'param_map' => S::map('Only for this device, in place of the param_map of the redirect.'),
                    ], ['match', 'to']), 'In order: the first that fits wins.', 10),
                ], ['from']),
                function (array $a, ToolContext $x): array {
                    $c = Timing::changeset($this->changesets, $a);
                    $x->target('redirect', null, $c?->id);
                    $rules = Data::maps($a, 'rules');
                    if (trim(Data::str($a, 'to')) === '' && $rules === []) {
                        if (!array_key_exists('to', $a)) {
                            throw new ToolError('redirect_needs_target');
                        }

                        return ['from' => Data::str($a, 'from'), 'removed' => $this->redirects->delete(Data::str($a, 'from'), $c)] + Timing::answer($c);
                    }
                    $status = isset($a['permanent']) ? (Data::bool($a, 'permanent') ? 301 : 302) : null;
                    [$r, $warnings] = $this->redirects->save(Data::str($a, 'from'), Data::str($a, 'to'), $status, Data::bool($a, 'preserve_query', true), $rules, Data::map($a, 'param_map'), $c);
                    if ($rules !== [] && $c === null) {
                        // A página deste endereço pode estar pronta em arquivo, que é servido antes de qualquer regra.
                        $this->db->afterCommit(fn () => $this->cache->clear());
                    }

                    return $this->redirect(Data::str($a, 'from'), $r) + Timing::answer($c) + ($warnings === [] ? [] : ['warnings' => $warnings]);
                },
                write: true,
                output: S::obj(['from' => S::str(), 'to' => S::str(), 'removed' => S::bool(), 'warnings' => S::arr(S::str())], ['from'], '', true),
            ),
            new Tool(
                'redirect_list',
                'content:read',
                'List the redirects of the site, newest first, with their device rules. problems says what is wrong with one: a target of this site that no longer exists, or devices left without a page.',
                S::obj(['from' => S::str('Only the one of this address.', 500), 'limit' => S::int('Default 50.', 1, 200), 'offset' => S::int('', 0)]),
                function (array $a): array {
                    $limit = Data::int($a, 'limit', 50);
                    $offset = Data::int($a, 'offset');
                    $from = Data::str($a, 'from');
                    $out = [];
                    foreach ($this->redirects->list($limit, $offset, $from) as $x) {
                        $problems = $this->redirects->problems($x['from'], $x['redirect']);
                        $out[] = $this->redirect($x['from'], $x['redirect']) + ['automatic' => $x['automatic']] + ($problems === [] ? [] : ['problems' => $problems]);
                    }
                    $total = $from === '' ? $this->redirects->count() : count($out);

                    return ['redirects' => $out, 'total' => $total] + ($offset + count($out) < $total && $out !== [] ? ['next_offset' => $offset + count($out)] : []);
                },
                output: S::obj(['redirects' => S::arr(S::map()), 'total' => S::int()], ['redirects', 'total'], '', true),
            ),
        ];
    }

    /**
     * @param array{target: string, status: int, preserve_query: bool, param_map: array<string, string>, rules: list<array{match: array{device: string}, to: string, status: int, param_map?: array<string, string>}>} $r
     *
     * @return array<string, mixed>
     */
    private function redirect(string $from, array $r): array
    {
        return ['from' => $from, 'to' => $r['target'], 'permanent' => $r['status'] === 301, 'preserve_query' => $r['preserve_query']] + ($r['param_map'] === [] ? [] : ['param_map' => $r['param_map']])
            + ($r['rules'] === [] ? [] : ['rules' => $r['rules'], 'other_devices' => $r['target'] === '' ? "see the page published at $from" : 'go to ' . $r['target']]);
    }
}
