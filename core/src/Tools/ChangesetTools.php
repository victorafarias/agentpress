<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Actors;
use AgentPress\Content\Changeset;
use AgentPress\Content\ChangesetExtensions;
use AgentPress\Content\Changesets;
use AgentPress\Content\Diff;
use AgentPress\Content\FieldValues;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\Types;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Settings\Settings;
use AgentPress\Site\Preview;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

final readonly class ChangesetTools implements ToolProvider
{
    /** Mudanças de cada item na resposta curta. As outras são contadas em more_changes. */
    private const IN_SHORT = 20;

    public function __construct(
        private Changesets $changesets,
        private ChangesetExtensions $extensions,
        private ObjectStore $store,
        private Actors $actors,
        private Preview $preview,
        private Types $types,
        private Settings $settings,
        private Config $config,
    ) {
    }

    public function tools(): array
    {
        $id = S::id('Changeset id.');
        $out = S::obj(['changeset_id' => S::str(), 'status' => S::enum(['open', 'published', 'reverted', 'discarded'])], ['changeset_id', 'status'], '', true);

        return [
            new Tool(
                'changeset_open',
                'content:write',
                'Start a changeset: a group of edits that goes live together. Every edit tool asks for its id. Nothing is public until changeset_publish.',
                S::obj(['title' => S::str('Short summary of the change, in the site language. The owner reads it in the panel.', 190), 'reason' => S::str('Why this change is being made, in plain language.', 2000)], ['title']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->open(Data::str($a, 'title'), Data::str($a, 'reason'), $x->actor());
                    $x->target('changeset', $c->publicId, $c->id);

                    return ['changeset_id' => $c->publicId, 'status' => $c->status];
                },
                write: true,
                output: $out,
            ),
            new Tool(
                'changeset_get',
                'content:read',
                'See what a changeset contains, what changed in each item and whether something else was published over it. Each change comes in short, around the first difference; full brings everything.',
                S::obj([
                    'changeset_id' => $id,
                    'full' => S::bool('True: whole values before and after, new items included. CSS, templates and other long texts come as a unified diff, in "diff": applied to the text before, it gives the text after. Can be long: use item with it.'),
                    'item' => S::str('Only one item: its entry_id, revision or handle, as in the answer without this filter. For two items with the same handle, kind:handle, for example template:page.', 200),
                ], ['changeset_id']),
                function (array $a): array {
                    return $this->describe($this->changesets->find(Data::str($a, 'changeset_id')), Data::bool($a, 'full'), Data::str($a, 'item'));
                },
                output: $out,
            ),
            new Tool(
                'changeset_list',
                'content:read',
                'List changesets, newest first. Use it to find what to undo or an unfinished changeset to continue.',
                S::obj(['status' => S::enum(['open', 'published', 'reverted', 'discarded', 'all'], 'Default: all.'), 'limit' => S::int('Default 20.', 1, 100), 'offset' => S::int('', 0)]),
                function (array $a): array {
                    $s = Data::str($a, 'status', 'all');
                    $statuses = $s === 'all' ? ['open', 'published', 'reverted', 'discarded'] : [$s];
                    $limit = Data::int($a, 'limit', 20);
                    $offset = Data::int($a, 'offset');
                    $rows = array_map(fn (array $r): array => $this->brief(Changeset::from($r)) + ['items' => Data::int($r, 'items')], $this->changesets->list($statuses, $limit, $offset));
                    $total = $this->changesets->count($statuses);

                    return ['changesets' => $rows, 'total' => $total] + ($offset + count($rows) < $total ? ['next_offset' => $offset + count($rows)] : []);
                },
                output: S::obj(['changesets' => S::arr(S::map()), 'total' => S::int()], ['changesets', 'total'], '', true),
            ),
            new Tool(
                'changeset_preview',
                'content:read',
                'Get a temporary link (24 hours) that shows the site with the changeset applied. Anyone with the link can open it. The live site does not change.',
                S::obj(['changeset_id' => $id, 'path' => S::str('Page to open first. Default: the first changed page.', 500)], ['changeset_id']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->find(Data::str($a, 'changeset_id'));
                    if ($c->status !== 'open') {
                        throw new ToolError('changeset_closed', ['status' => $c->status]);
                    }
                    $x->target('changeset', $c->publicId, $c->id);
                    $pages = [];
                    foreach ($this->pagesOf($c) as $r) {
                        $pages[] = ['title' => Data::str($r->payload, 'title'), 'path' => Data::str($r->payload, 'path')];
                    }
                    $path = Data::str($a, 'path', $pages[0]['path'] ?? '/');
                    $this->extensions->preview($c);
                    $p = $this->preview->issue($c, Text::validPath(Text::path($path)) ? Text::path($path) : '/');

                    return ['url' => $p['url'], 'expires_in_hours' => $p['hours'], 'changed_pages' => array_map(fn (array $q): array => $q + ['url' => $this->config->page($q['path']) . '?previa=' . $p['token']], array_slice($pages, 0, 30))];
                },
                sensitive: true,
                output: S::obj(['url' => S::str(), 'expires_in_hours' => S::int(), 'changed_pages' => S::arr(S::map())], ['url'], '', true),
            ),
            new Tool(
                'changeset_publish',
                'content:publish',
                'Put everything in the changeset live at once, or schedule it with publish_at. If someone else changed the same item in the meantime, nothing is published and the answer says what changed.',
                S::obj(['changeset_id' => $id, 'publish_at' => S::str('Optional: YYYY-MM-DDTHH:MM in the site time zone. Send an empty string to cancel a schedule.', 40)], ['changeset_id']),
                $this->publish(...),
                write: true,
                transactional: false,
                output: $out,
            ),
            new Tool(
                'changeset_revert',
                'content:publish',
                'Undo a published changeset: publishes a new changeset with the previous versions. History is kept.',
                S::obj(['changeset_id' => $id, 'reason' => S::str('Why it is being undone.', 2000)], ['changeset_id']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->find(Data::str($a, 'changeset_id'));
                    $x->target('changeset', $c->publicId, $c->id);
                    $this->allowed($c, $x, 'changeset_revert');
                    $b = $this->changesets->revert($c, $x->actor(), Data::str($a, 'reason'));

                    return ['changeset_id' => $c->publicId, 'status' => 'reverted', 'reverted_by' => $b->publicId];
                },
                write: true,
                transactional: false,
                destructive: true,
                output: $out,
            ),
            new Tool('changeset_discard', 'content:write', 'Throw away an open changeset. Drafts created in it are removed and their addresses are released.', S::obj(['changeset_id' => $id], ['changeset_id']), function (array $a, ToolContext $x): array {
                $c = $this->changesets->find(Data::str($a, 'changeset_id'));
                $x->target('changeset', $c->publicId, $c->id);
                $this->changesets->discard($c);

                return ['changeset_id' => $c->publicId, 'status' => 'discarded'];
            }, write: true, destructive: true, output: $out),
        ];
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    private function publish(array $a, ToolContext $x): array
    {
        $c = $this->changesets->find(Data::str($a, 'changeset_id'));
        $x->target('changeset', $c->publicId, $c->id);
        $this->allowed($c, $x, 'changeset_publish');
        if (array_key_exists('publish_at', $a)) {
            $at = Data::str($a, 'publish_at');
            if ($at === '') {
                $this->changesets->unschedule($c);

                return ['changeset_id' => $c->publicId, 'status' => 'open', 'scheduled' => false];
            }
            $tz = $this->settings->str('site.timezone');
            $utc = FieldValues::utc($at, $tz);
            if ($utc === null || strlen($at) < 16) {
                throw new ToolError('invalid_date', ['value' => $at]);
            }
            if ($utc > Clock::sql()) {
                $this->changesets->schedule($c, $utc);

                return ['changeset_id' => $c->publicId, 'status' => 'open', 'scheduled' => true, 'publish_at' => Clock::iso($utc), 'time_zone' => $tz];
            }
        }
        $done = $this->changesets->publish($c, $x->actor());
        $pages = [];
        foreach ($this->pagesOf($done) as $r) {
            $pages[] = $this->config->page(Data::str($r->payload, 'path'));
        }

        return ['changeset_id' => $done->publicId, 'status' => $done->status, 'published_at' => Clock::iso($done->publishedAt), 'pages' => array_slice($pages, 0, 50)];
    }

    /** @return list<Revision> as entradas do pacote que ficam no ar em um endereço próprio */
    private function pagesOf(Changeset $c): array
    {
        $pageless = $this->store->with($c->id, fn (): array => $this->types->pageless());

        return array_values(array_filter($this->store->stagedIn($c->id), static fn (Revision $r): bool => $r->operation === 'upsert' && isset($r->payload['type'], $r->payload['path']) && !in_array($r->payload['type'], $pageless, true)));
    }

    /** Pacote com plugin só entra ou sai do ar pela mão de quem pode escrever código, e com configurações, de quem pode mudá-las. */
    private function allowed(Changeset $c, ToolContext $x, string $tool): void
    {
        foreach ($this->extensions->scopes($c) as $scope) {
            if (!$x->principal->can($scope)) {
                throw new ToolError('missing_scope', ['scope' => $scope, 'tool' => $tool]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function brief(Changeset $c): array
    {
        return array_filter([
            'changeset_id' => $c->publicId, 'title' => $c->title, 'status' => $c->status, 'by' => $this->actors->name($c->actorType, $c->actorId), 'created_at' => Clock::iso($c->createdAt),
            'published_at' => Clock::iso($c->publishedAt), 'publish_at' => Clock::iso($c->publishAt), 'reverts' => $c->revertsId === null ? null : $this->changesets->byId($c->revertsId)->publicId,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @return array<string, mixed> */
    private function describe(Changeset $c, bool $full, string $only): array
    {
        $items = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $o = $this->store->byId($r->objectId);
            $base = $r->base === null ? null : $this->store->revision($r->base);
            $items[] = array_filter([
                'kind' => $o?->kind, 'entry_id' => $o?->kind === 'entry' ? $o->publicId : null, 'handle' => $o?->handle, 'title' => Data::str($r->payload, 'title', Data::str($r->payload, 'name', Data::str($r->payload, 'label'))),
                'path' => $r->payload['path'] ?? null, 'operation' => $r->operation === 'upsert' ? ($base === null ? 'create' : 'update') : $r->operation, 'revision' => $r->publicId,
                // Um componente ou modelo novo é o próprio código: sem ele, não há o que revisar.
                'changes' => $r->operation === 'upsert' ? Diff::of($base->payload ?? (in_array($o?->kind, ['component', 'template'], true) ? [] : null), $r->payload, PHP_INT_MAX, $full) : null,
            ], static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
        }
        array_push($items, ...$this->extensions->describe($c, $full));
        if ($only !== '') {
            $names = static fn (array $i): array => array_values(array_filter([Data::str($i, 'entry_id'), Data::str($i, 'revision'), Data::str($i, 'handle'), Data::str($i, 'kind') . ':' . Data::str($i, 'handle')]));
            $all = $items;
            $items = array_values(array_filter($items, static fn (array $i): bool => in_array($only, $names($i), true)));
            if ($items === []) {
                throw new ToolError('changeset_item_not_found', ['item' => $only], ['available' => array_map(static fn (array $i): string => Data::str($i, 'entry_id', Data::str($i, 'kind') . ':' . Data::str($i, 'handle')), $all)]);
            }
        }
        foreach ($items as $n => $i) {
            $changes = Data::maps($i, 'changes');
            if (!$full && count($changes) > self::IN_SHORT) {
                $items[$n] = ['changes' => array_slice($changes, 0, self::IN_SHORT), 'more_changes' => count($changes) - self::IN_SHORT] + $i;
            }
        }
        $conflicts = $c->status === 'open' ? $this->changesets->conflicts($c) : [];

        return $this->brief($c) + array_filter(['reason' => $c->reason, 'items' => $items, 'conflicts' => $conflicts], static fn (mixed $v): bool => $v !== '' && $v !== []);
    }
}
