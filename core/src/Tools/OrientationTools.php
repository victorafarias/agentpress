<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Analytics\ConsentNotice;
use AgentPress\Backup\BackupJob;
use AgentPress\Content\Changesets;
use AgentPress\Content\Menus;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Redirects;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Forms\Captcha;
use AgentPress\Forms\RemoteAction;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\System\Health;
use AgentPress\Theme\Components;
use AgentPress\Theme\DesignEditor;
use AgentPress\Theme\Fonts;
use AgentPress\Theme\SkipLink;
use AgentPress\Theme\Themes;
use AgentPress\Tracking\Tracking;
use AgentPress\Update\UpdateJob;

final readonly class OrientationTools implements ToolProvider
{
    public function __construct(
        private Settings $settings,
        private Config $config,
        private Types $types,
        private ObjectStore $store,
        private Menus $menus,
        private Changesets $changesets,
        private Redirects $redirects,
        private Health $health,
        private Queue $queue,
        private Guides $guides,
        private Translator $t,
        private Db $db,
        private RemoteAction $remote,
        private Captcha $captcha,
        private Fonts $fonts,
        private Themes $themes,
        private Components $components,
        private DesignEditor $editor,
        private SkipLink $skip,
        private Tracking $tracking,
    ) {
    }

    public function tools(): array
    {
        return [
            new Tool('site_overview', null, 'Start here: what the site is, its content types, menus, forms, open changesets and what this token can do.', S::obj([]), $this->overview(...), output: S::obj(['site' => S::map(), 'you_can' => S::arr(S::str())], ['site'], '', true)),
            new Tool('guide_read', null, 'Read a short guide with ready-to-use examples. Without topic, lists the topics, including the manual for the site owner: connecting, backups, updates, troubleshooting.', S::obj(['topic' => S::str('For example quick-start, blocks, types, theme, components, templates.', 40), 'language' => S::enum(['en', 'pt-BR'], 'Default en.')]), function (array $a): array {
                $l = Data::str($a, 'language', 'en');
                $topic = Data::str($a, 'topic');
                if ($topic === '') {
                    return ['topics' => $this->guides->topics($l)];
                }

                return ['topic' => $topic, 'text' => $this->guides->read($topic, $l) ?? throw new ToolError('guide_not_found', ['topic' => $topic], ['available' => array_keys($this->guides->topics($l))])];
            }, output: S::obj(['topics' => S::map(), 'topic' => S::str(), 'text' => S::str()])),
            new Tool('site_diagnose', 'content:read', 'Check the health of the site: scheduled tasks, e-mail, storage, pages without description, images without alt text, broken internal links and redirects, forms that cannot reach their API, component fields that change nothing, pages with two links to skip to the content, tracking events that never arrive.', S::obj([]), $this->diagnose(...), output: S::obj(['system' => S::arr(S::map()), 'content' => S::arr(S::map())], ['system', 'content'])),
            new Tool('job_get', null, 'Follow a background task by the job_id another tool returned.', S::obj(['job_id' => S::id('Job id.')], ['job_id']), function (array $a): array {
                $j = $this->queue->get(Data::str($a, 'job_id')) ?? throw new ToolError('job_not_found', ['id' => Data::str($a, 'job_id')]);

                // O conteúdo da tarefa pode ter dados de visitantes: só a situação sai daqui.
                // As tarefas do sistema não têm: nelas o resultado interessa ao agente.
                $system = in_array($j['type'], [BackupJob::type(), UpdateJob::type()], true);

                return array_filter(['result' => $system ? Json::map($j['result'] ?? null) ?: null : null, 'error' => $system ? $j['error'] ?? null : null, 'job_id' => $j['public_id'], 'type' => $j['type'], 'status' => $j['status'], 'progress' => $j['progress'] ?? null, 'finished_at' => Clock::iso($j['finished_at'] ?? null)], static fn (mixed $v): bool => $v !== null);
            }, output: S::obj(['job_id' => S::str(), 'status' => S::str(), 'result' => S::map('Only for backups and updates.')], ['job_id', 'status'], '', true)),
        ];
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    private function overview(array $a, ToolContext $x): array
    {
        $p = $x->principal;
        $counts = [];
        foreach ($this->db->rows("SELECT type_handle, SUM(status = 'published') AS published, SUM(status IN ('draft', 'scheduled')) AS draft FROM {entries} GROUP BY type_handle") as $r) {
            $counts[Data::str($r, 'type_handle')] = ['published' => Data::int($r, 'published'), 'draft' => Data::int($r, 'draft')];
        }
        $types = [];
        foreach ($this->types->all() as $h => $t) {
            $types[] = ['type' => $h, 'label' => $t['label'], 'addresses' => Types::hasPage($t) ? Data::str($t, 'path_prefix') . '/…' : 'none: items have no page', 'fields' => array_keys(Types::fields($t))] + ($counts[$h] ?? ['published' => 0, 'draft' => 0]);
        }
        $menus = [];
        foreach (array_keys($this->store->all('menu')) as $h) {
            $menus[$h] = array_map(static fn (array $i): string => Data::str($i, 'label') . ' → ' . Data::str($i, 'href'), $this->menus->resolve($h));
        }
        $home = $this->db->row("SELECT o.public_id, e.title FROM {entries} e JOIN {objects} o ON o.id = e.object_id WHERE e.path = '/' AND e.status = 'published'");
        $open = array_map(static fn (array $c): array => ['changeset_id' => $c['public_id'], 'title' => $c['title'], 'items' => $c['items'] ?? 0], $this->changesets->list(['open'], 10));

        return [
            'site' => ['name' => $this->settings->str('site.name'), 'description' => $this->settings->str('site.description'), 'url' => $this->config->url() . '/', 'content_language' => $this->settings->str('site.locale'), 'time_zone' => $this->settings->str('site.timezone'), 'version' => Version::CURRENT],
            'home_page' => $home === null ? 'none yet: create a page with path "/"' : ['entry_id' => $home['public_id'], 'title' => $home['title']],
            'types' => $types, 'menus' => $menus === [] ? 'none yet: menu_save with handle "' . $this->settings->str('site.header_menu') . '"' : $menus,
            'forms' => array_keys($this->store->all('form')), 'open_changesets' => $open,
            'you_can' => $p->scopes, 'how_to_change_things' => $p->can('content:write') ? ['changeset_open', 'content_create or other edit tools with changeset_id', 'changeset_preview', 'changeset_publish'] : 'this token only reads',
            'guides' => array_keys($this->guides->topics(people: false)),
        ];
    }

    /** @return array<string, mixed> */
    private function diagnose(): array
    {
        $system = array_map(fn (array $c): array => ['check' => $this->t->t($c['nome']), 'status' => ['ok' => 'ok', 'atencao' => 'warning', 'falha' => 'failure'][$c['tipo']] ?? $c['tipo'], 'message' => $this->t->t($c['texto'], $c['params'])], $this->health->checks());
        $content = [];
        $pageless = $this->types->pageless();
        $pages = array_filter($this->db->rows("SELECT path, type_handle FROM {entries} WHERE status = 'published'"), static fn (array $r): bool => !in_array($r['type_handle'], $pageless, true));
        $paths = array_fill_keys(array_map(static fn (array $r): string => Data::str($r, 'path'), $pages), true);
        foreach ($this->types->all() as $t) {
            $paths[Data::str($t, 'archive_path')] = true;
        }
        $noDescription = $noAlt = $broken = $twice = [];
        foreach ($this->db->rows("SELECT o.public_id, e.path, e.type_handle, r.payload FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.status = 'published' ORDER BY e.object_id LIMIT 2000") as $r) {
            $p = Json::map($r['payload']);
            if (!in_array($r['type_handle'], $pageless, true) && Data::str($p, 'seo.description') === '' && Data::str($p, 'fields.summary') === '') {
                $noDescription[] = $r['path'];
            }
            if (!in_array($r['type_handle'], $pageless, true) && ($also = $this->skip->repeated($p)) !== []) {
                $twice[] = ['page' => $r['path'], 'components' => $also];
            }
            preg_match_all('#(?:href=\\\\?"|"href":\s?")(\\\\?/[^"\\\\?\#]*(?:\\\\/[^"\\\\?\#]*)*)#', Data::str($r, 'payload'), $m);
            foreach ($m[1] as $href) {
                $href = str_replace('\/', '/', $href);
                $clean = $href === '/' ? '/' : rtrim($href, '/');
                if (!isset($paths[$clean]) && !$this->redirects->native($clean) && $this->redirects->find($clean) === null) {
                    $broken[] = ['page' => $r['path'], 'link' => $clean];
                }
            }
        }
        $redirects = [];
        foreach ($this->redirects->list(500) as $x) {
            foreach ($this->redirects->problems($x['from'], $x['redirect']) as $why) {
                $redirects[] = ['from' => $x['from'], 'problem' => $why];
            }
        }
        $forms = [];
        foreach ($this->store->all('form') as $h => $f) {
            foreach ($this->remote->blocked(Data::map($f, 'remote_action')) as $why) {
                $forms[] = ['form' => $h, 'problem' => $why['problem']];
            }
            $forward = Data::str($f, 'captcha_mode') === 'forward';
            if (Data::str($f, 'captcha') !== '' && !$this->captcha->ready($forward)) {
                $forms[] = ['form' => $h, 'problem' => $forward ? Captcha::MISSING_SITE_KEY : Captcha::MISSING];
            }
        }
        foreach ($this->db->rows("SELECT public_id, file_name FROM {media} WHERE mime LIKE 'image/%' AND alt = '' AND trashed_at IS NULL LIMIT 50") as $r) {
            $noAlt[] = ['media_id' => $r['public_id'], 'file_name' => $r['file_name']];
        }
        $fonts = $this->fonts->problems($this->themes->current(), implode(' ', array_map(static fn (array $c): string => Data::str($c, 'css'), [...array_values($this->components->all()), ...array_values($this->store->all('template'))])) . implode(' ', array_map(fn (string $k): string => Data::str($this->themes->current(), $k), Themes::SHEETS)) . ($this->settings->bool('consent.enabled') ? ' ' . ConsentNotice::families($this->themes->current(), $this->settings->map('consent.fonts')) : ''));
        $unused = [];
        foreach ($this->editor->allUnusedFields() as $h => $fields) {
            $unused[] = ['component' => $h, 'fields' => $fields];
        }
        $lost = [];
        foreach ($this->tracking->dropped() as $id => $events) {
            $lost[] = ['service' => $id, 'events' => $events];
        }
        foreach ([['tracking_events_that_never_arrive', $lost, 'the ID starts with GT-, the name of the tag, and Google drops every event sent to it. Ask the owner for the ID that starts with G-, in Google Analytics, Admin, Data streams, and send it in config.measurement_id with tracking_save'], ['component_fields_without_effect', $unused, 'people fill these fields in the panel and nothing changes on the page. Show each one in the template, or take it out of the schema, with component_save or plugin_write'], ['two_links_to_skip_to_the_content', $twice, 'who uses a keyboard or a screen reader gets the same link twice. If the page has no header and the component is the first block, declare "capabilities": ["skip-link"] in it, with component_save or component.json, and the link of the system leaves. If not, take the link out of the component: the page already has one'], ['fonts_that_do_not_load', $fonts, 'until then the text shows in a font of the system. In "fonts" of theme_update, declare a file that is in the library, or set another font, or ask the owner'], ['no_description', $noDescription, 'set seo.description with content_update'], ['images_without_alt', $noAlt, 'set alt with media_update'], ['broken_links', $broken, 'fix the link or create the page or a redirect_save'], ['broken_redirects', $redirects, 'send the redirect again with redirect_save, or publish the missing page'], ['forms_that_cannot_send', $forms, 'nobody can use these forms until the owner does this']] as [$k, $list, $fix]) {
            if ($list !== []) {
                $content[] = ['problem' => $k, 'count' => count($list), 'items' => array_slice($list, 0, 20), 'fix' => $fix];
            }
        }

        return ['system' => $system, 'content' => $content];
    }
}
