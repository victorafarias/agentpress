<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Themes;

/** Páginas, posts e itens de tipos próprios. Toda escrita prepara uma versão dentro de um pacote. */
final readonly class Entries
{
    /** Endereços do próprio sistema. */
    private const RESERVED = '#^/(painel|mcp|oauth|\.well-known|_ap|assets|media|agentpress[a-z-]*|instalar|index\.php|robots\.txt|sitemap[a-z0-9.-]*|feed\.xml|llms\.txt|favicon\.ico)(/|$)#';
    private const PATHS_LOCK = '_paths_lock';

    public function __construct(
        private Db $db,
        private ObjectStore $store,
        private Changesets $changesets,
        private Types $types,
        private FieldValues $fields,
        private Blocks $blocks,
        private Terms $terms,
        private Projector $projector,
        private MediaLibrary $media,
        private Settings $settings,
        private Config $config,
        private Themes $themes,
    ) {
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array{StoredObject, Revision}
     */
    public function create(Changeset $c, array $in): array
    {
        return $this->store->with($c->id, function () use ($c, $in): array {
            $type = $this->types->get(Data::str($in, 'type'));
            $payload = $this->payload(['type' => $type['handle'], 'locale' => $this->settings->str('site.locale'), 'visibility' => 'public'], $in, $type, true);
            $this->reserve($payload, null, $c->id);
            $o = $this->store->ensure('entry', null);
            $r = $this->changesets->stage($c, $o, $payload);
            $this->projector->draft($o, $r, $c->publishAt !== null);

            return [$o, $r];
        });
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array{StoredObject, Revision}
     */
    public function update(Changeset $c, StoredObject $o, array $in): array
    {
        return $this->store->with($c->id, function () use ($c, $o, $in): array {
            $now = $this->working($c, $o);
            $type = $this->types->get(Data::str($now->payload, 'type'));
            $base = Data::strOrNull($in, 'base_revision');
            if (array_key_exists('structured_data_edits', $in)) {
                // Um caminho como offers.0.price só quer dizer a mesma coisa na versão que foi lida.
                $this->changesets->read($c, $o, $base ?? throw new ToolError('base_revision_needed', ['read' => 'content_get']));
            }
            $payload = $this->payload($now->payload, $in, $type, false);
            if ($payload['path'] !== ($now->payload['path'] ?? '')) {
                $this->reserve($payload, $o->id, $c->id);
            }

            return [$o, $this->stage($c, $o, $payload, $base)];
        });
    }

    /**
     * @param list<array<string, mixed>> $ops
     *
     * @return array{StoredObject, Revision}
     */
    public function patchBlocks(Changeset $c, StoredObject $o, array $ops, ?string $base): array
    {
        return $this->store->with($c->id, function () use ($c, $o, $ops, $base): array {
            $now = $this->working($c, $o);
            $payload = $now->payload;
            $payload['blocks'] = $this->blocks->patch(Data::maps($payload, 'blocks'), $ops);

            return [$o, $this->stage($c, $o, $payload, $base)];
        });
    }

    /** Tira do ar (unpublish) ou manda para a lixeira (trash) quando o pacote for publicado. */
    public function remove(Changeset $c, StoredObject $o, string $operation): string
    {
        $now = $this->working($c, $o);
        if ($this->store->current($o) === null) {
            $this->changesets->unstage($c, $o);

            return 'draft_removed';
        }
        $this->changesets->stage($c, $o, $now->payload, $operation);

        return $operation;
    }

    /** @param array<string, mixed> $payload */
    private function stage(Changeset $c, StoredObject $o, array $payload, ?string $base): Revision
    {
        $r = $this->changesets->stage($c, $o, $payload, 'upsert', $base === null ? null : $this->changesets->read($c, $o, $base));
        $this->projector->draft($o, $r, $c->publishAt !== null);

        return $r;
    }

    /** Versão sobre a qual o pacote trabalha: a que já está nele ou a última aplicada. */
    private function working(Changeset $c, StoredObject $o): Revision
    {
        $r = $this->store->staged($c->id, $o->id);
        if ($r !== null) {
            return $r;
        }
        $current = $this->store->current($o);
        $r = $current === null ? null : $this->store->revision($current);
        if ($r === null) {
            $other = $this->db->value("SELECT c.public_id FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND c.status = 'open' LIMIT 1", [$o->id]);
            throw new ToolError('draft_elsewhere', ['changeset' => Data::toStr($other)], array_filter(['changeset_id' => $other]));
        }

        return $r;
    }

    public function object(string $publicId): StoredObject
    {
        $o = $this->store->find($publicId);
        if ($o === null || $o->kind !== 'entry') {
            throw new ToolError('entry_not_found', ['id' => $publicId]);
        }

        return $o;
    }

    public function byPath(string $path): ?StoredObject
    {
        $v = $this->db->value('SELECT object_id FROM {entries} WHERE locale = ? AND path_hash = ?', [$this->settings->str('site.locale'), Projector::pathHash(Text::path($path))]);

        return $v === null ? null : $this->store->byId(Data::toInt($v));
    }

    /**
     * Versão para leitura: a do pacote, a publicada ou a última aplicada.
     */
    public function read(StoredObject $o, ?Changeset $c): Revision
    {
        if ($c !== null) {
            $r = $this->store->staged($c->id, $o->id);
            if ($r !== null) {
                return $r;
            }
        }
        $current = $this->store->current($o);
        $r = $current === null ? null : $this->store->revision($current);
        if ($r !== null) {
            return $r;
        }
        $d = $this->db->row("SELECT r.* FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND c.status = 'open' ORDER BY r.id DESC LIMIT 1", [$o->id]);

        return $d === null ? throw new ToolError('entry_not_found', ['id' => $o->publicId]) : Revision::from($d);
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $in
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    private function payload(array $base, array $in, array $type, bool $new): array
    {
        $p = $base;
        $problems = [];
        if ($new || array_key_exists('title', $in)) {
            $p['title'] = Text::clean(Data::str($in, 'title'), 200);
            if ($p['title'] === '') {
                $problems[] = ['field' => 'title', 'problem' => 'required'];
            }
        }
        if ($new || Data::str($in, 'path') !== '') {
            $path = Data::str($in, 'path');
            $p['path'] = $path !== '' ? Text::path($path) : Text::path(Data::str($type, 'path_prefix') . '/' . Text::slug(Data::str($p, 'title')));
        }
        if ($new || array_key_exists('blocks', $in)) {
            $p['blocks'] = $this->blocks->normalize(Data::list($in, 'blocks'));
        }
        if ($new || array_key_exists('fields', $in)) {
            $merged = array_filter(array_replace(Data::map($base, 'fields'), Data::map($in, 'fields')), static fn (mixed $v): bool => $v !== null);
            [$p['fields'], $bad] = $this->fields->check($merged, $type);
            $problems = [...$problems, ...$bad];
        }
        if ($new || array_key_exists('terms', $in)) {
            $p['terms'] = array_filter(array_replace(Data::map($base, 'terms'), $this->terms->check(Data::map($in, 'terms'), $type), array_map(static fn (): array => [], array_filter(Data::map($in, 'terms'), static fn (mixed $v): bool => $v === [] || $v === null))));
        }
        if (array_key_exists('seo', $in) || array_key_exists('structured_data_edits', $in)) {
            $seo = array_replace(Data::map($base, 'seo'), Data::map($in, 'seo'));
            if (array_key_exists('structured_data_edits', $in)) {
                if (array_key_exists('structured_data', Data::map($in, 'seo'))) {
                    $problems[] = ['field' => 'structured_data_edits', 'problem' => 'send the whole list in seo.structured_data or the edits, not both'];
                }
                $seo['structured_data'] = StructuredData::edit(Data::maps($seo, 'structured_data'), Data::maps($in, 'structured_data_edits'), static function (string $field, string $why) use (&$problems): void {
                    $problems[] = ['field' => 'structured_data_edits.' . $field, 'problem' => $why];
                });
            }
            $image = Data::str($seo, 'image');
            if ($image !== '' && !$this->media->exists($image)) {
                $problems[] = ['field' => 'seo.image', 'problem' => 'no image with this id'];
            }
            $canonical = trim(Data::str($seo, 'canonical'));
            if ($canonical !== '' && !StructuredData::canonical($canonical)) {
                $problems[] = ['field' => 'seo.canonical', 'problem' => 'use a full https:// address or a path of this site such as /about, without #'];
            }
            $data = StructuredData::read($seo['structured_data'] ?? null, static function (string $field, string $why) use (&$problems): void {
                $problems[] = ['field' => rtrim('seo.structured_data.' . $field, '.'), 'problem' => $why];
            });
            $p['seo'] = array_filter([
                'title' => Text::clean(Data::str($seo, 'title'), 120), 'description' => Text::clean(Data::str($seo, 'description'), 320), 'image' => $image, 'noindex' => Data::bool($seo, 'noindex'), 'title_exact' => Data::bool($seo, 'title_exact'),
                'nofollow' => Data::bool($seo, 'nofollow'), 'canonical' => $canonical, 'structured_data' => $data, 'emit_schema_on_noindex' => Data::bool($seo, 'emit_schema_on_noindex'),
                'social_title' => Text::clean(Data::str($seo, 'social_title'), 120), 'social_description' => Text::clean(Data::str($seo, 'social_description'), 320),
            ], static fn (mixed $v): bool => $v !== '' && $v !== false && $v !== []);
        }
        if (array_key_exists('visibility', $in)) {
            $p['visibility'] = Data::str($in, 'visibility') === 'members' ? 'members' : 'public';
            if ($p['visibility'] === 'public') {
                unset($p['groups']);
            }
        }
        if (array_key_exists('groups', $in)) {
            $p['groups'] = Data::strings($in, 'groups');
            foreach ($p['groups'] as $i => $g) {
                if ($this->db->value('SELECT 1 FROM {member_groups} WHERE slug = ?', [$g]) === null) {
                    $problems[] = ['field' => "groups.$i", 'problem' => "no member group \"$g\""];
                }
            }
            if ($p['groups'] !== []) {
                $p['visibility'] = 'members';
            } else {
                unset($p['groups']);
            }
        }
        if (array_key_exists('parent', $in)) {
            $parent = Data::str($in, 'parent');
            if ($parent !== '' && ($this->store->find($parent)->kind ?? '') !== 'entry') {
                $problems[] = ['field' => 'parent', 'problem' => 'no entry with this id'];
            }
            $p['parent'] = $parent === '' ? null : $parent;
        }
        if (array_key_exists('template', $in)) {
            $t = Data::str($in, 'template');
            if ($t !== '' && $this->store->get('template', $t) === null) {
                $problems[] = ['field' => 'template', 'problem' => 'no such template. Create it with template_save'];
            }
            $p['template'] = $t === '' ? null : $t;
        }
        if (array_key_exists('theme_variant', $in)) {
            $v = Data::str($in, 'theme_variant');
            $known = array_keys(Data::map($this->themes->current(), 'variants'));
            if ($v !== '' && !in_array($v, $known, true)) {
                $problems[] = ['field' => 'theme_variant', 'problem' => ($known === [] ? 'the theme has no variants yet' : 'use one of: ' . implode(', ', $known)) . '. Create variants with theme_update, in this same changeset or already published'];
            }
            $p['theme_variant'] = $v === '' ? null : $v;
        }
        if (array_key_exists('page_style', $in)) {
            $theme = $this->themes->current();
            // As cores são conferidas com as que a página vai ter, já com a variante escolhida agora.
            $colors = Themes::pageColors($theme, isset(Data::map($theme, 'variants')[Data::str($p, 'theme_variant')]) ? Data::str($p, 'theme_variant') : '');
            $p['page_style'] = BlockStyle::readPage(Data::map($in, 'page_style'), $colors, static function (string $field, string $why) use (&$problems): void {
                $problems[] = ['field' => 'page_style.' . $field, 'problem' => $why];
            });
        }
        foreach (['hide_header', 'hide_footer', 'canvas_mode'] as $k) {
            if (array_key_exists($k, $in)) {
                $p[$k] = Data::bool($in, $k) ? true : null;
            }
        }
        if (array_key_exists('published_at', $in)) {
            $at = Data::str($in, 'published_at');
            $utc = $at === '' ? null : FieldValues::utc($at, $this->settings->str('site.timezone'));
            if ($at !== '' && $utc === null) {
                $problems[] = ['field' => 'published_at', 'problem' => 'send a date as YYYY-MM-DD or YYYY-MM-DDTHH:MM'];
            }
            $p['published_at'] = $utc === null ? null : str_replace(' ', 'T', $utc) . 'Z';
        }
        if (array_key_exists('author', $in)) {
            $p['author'] = $this->db->value('SELECT public_id FROM {users} WHERE public_id = ?', [Data::str($in, 'author')]);
        }
        if ($problems !== []) {
            throw new ToolError('invalid_content', ['n' => count($problems)], ['problems' => array_slice($problems, 0, 12)]);
        }

        return array_filter($p, static fn (mixed $v): bool => $v !== null && $v !== []) + ['blocks' => [], 'fields' => []];
    }

    /**
     * O endereço fica reservado desde o rascunho, contra o que está no ar e contra outros pacotes abertos.
     *
     * @param array<string, mixed> $payload
     */
    private function reserve(array $payload, ?int $objectId, int $changesetId): void
    {
        $path = Data::str($payload, 'path');
        if (!Text::validPath($path)) {
            throw new ToolError('invalid_path', ['path' => $path]);
        }
        if (preg_match(self::RESERVED, $path) === 1) {
            throw new ToolError('path_reserved', ['path' => $path]);
        }
        // Uma linha travada até o fim da transação: duas reservas do mesmo endereço ficam em fila.
        $this->db->exec("INSERT IGNORE INTO {settings} (name, value, is_secret, autoload, updated_at) VALUES (?, '1', 0, 0, ?)", [self::PATHS_LOCK, Clock::sql()]);
        $this->db->value('SELECT name FROM {settings} WHERE name = ? FOR UPDATE', [self::PATHS_LOCK]);
        $holder = $this->db->row(
            'SELECT o.id, o.public_id, e.title, e.status FROM {entries} e JOIN {objects} o ON o.id = e.object_id WHERE e.locale = ? AND e.path_hash = ? AND o.id <> ? FOR UPDATE',
            [Data::str($payload, 'locale'), Projector::pathHash($path), $objectId ?? 0],
        );
        if ($holder !== null) {
            // Se quem ocupa o endereço sai dele neste mesmo pacote, a troca é permitida.
            $mine = $this->store->staged($changesetId, Data::int($holder, 'id'));
            if ($mine === null || ($mine->operation === 'upsert' && Data::str($mine->payload, 'path') === $path)) {
                throw new ToolError('path_taken', ['path' => $path], ['entry_id' => $holder['public_id'], 'title' => $holder['title'], 'status' => $holder['status']]);
            }
        }
        $moving = $this->db->rows(
            "SELECT r.payload, o.public_id FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id JOIN {objects} o ON o.id = r.object_id JOIN {entries} e ON e.object_id = o.id WHERE c.status = 'open' AND o.kind = 'entry' AND r.operation = 'upsert' AND e.status IN ('published','unpublished') AND o.id <> ?",
            [$objectId ?? 0],
        );
        foreach ($moving as $m) {
            $p = Data::toMap(json_decode(Data::str($m, 'payload'), true));
            if (Data::str($p, 'path') === $path) {
                throw new ToolError('path_taken', ['path' => $path], ['entry_id' => $m['public_id'], 'title' => Data::str($p, 'title'), 'status' => 'reserved by another open changeset']);
            }
        }
    }

    /**
     * O que passaria despercebido na restrição de acesso: arquivo aberto em página fechada, e o contrário.
     *
     * @param array<string, mixed> $p
     *
     * @return list<string>
     */
    public function warnings(array $p): array
    {
        $closed = Data::str($p, 'visibility') === 'members';
        $groups = Data::strings($p, 'groups');
        sort($groups);
        $text = Json::encode([$p['blocks'] ?? [], $p['fields'] ?? [], $p['seo'] ?? []]);
        preg_match_all('/"([0-7][0-9A-HJKMNP-TV-Z]{25})"|\/_ap\/arquivo\/([0-7][0-9A-HJKMNP-TV-Z]{25})/', $text, $ids);
        preg_match_all('~/media/([\w./-]+)~', $text, $paths);
        $files = [];
        foreach (array_filter(array_unique([...$ids[1], ...$ids[2]])) as $id) {
            $files[$id] = $this->media->find($id);
        }
        foreach (array_unique($paths[1]) as $path) {
            $id = $this->db->value('SELECT public_id FROM {media} WHERE storage_path = ? AND trashed_at IS NULL', [$path]);
            if (is_string($id)) {
                $files[$id] = $this->media->find($id);
            }
        }
        $out = [...$this->frame($p), ...self::circle(Data::maps($p, 'blocks'), Data::str($p, 'path'))];
        foreach (array_filter($files) as $m) {
            $mine = $m->groups;
            if ($closed && !$m->restricted()) {
                $out[] = "file {$m->publicId} ({$m->fileName}) is public: anyone with its address opens it. If it should follow the page, use media_update with visibility members" . ($groups === [] ? '' : ' and groups ' . Json::encode($groups));
            } elseif ($closed && $groups !== [] && ($mine === [] || array_diff($mine, $groups) !== [])) {
                $out[] = "file {$m->publicId} ({$m->fileName}) opens for more people than the page. Use media_update with groups " . Json::encode($groups);
            } elseif (!$closed && $m->restricted()) {
                $out[] = "file {$m->publicId} ({$m->fileName}) is only for members, so visitors of this public page will not see it";
            }
        }

        return array_slice($out, 0, 10);
    }

    /**
     * Uma página que redireciona para ela mesma não leva a lugar nenhum.
     *
     * @param list<array<string, mixed>> $blocks
     *
     * @return list<string>
     */
    private static function circle(array $blocks, string $path): array
    {
        $out = [];
        foreach ($blocks as $b) {
            $to = Data::str($b, 'props.to');
            if (Data::str($b, 'component') === 'core/redirect' && str_starts_with($to, '/') && Text::path((string) parse_url($to, PHP_URL_PATH)) === $path) {
                $out[] = 'the core/redirect of this page points to the page itself: nobody is sent anywhere';
            }
            array_push($out, ...self::circle(Data::maps($b, 'children'), $path));
        }

        return $out;
    }

    /**
     * O que a página perde quando esconde uma parte da moldura.
     *
     * @param array<string, mixed> $p
     *
     * @return list<string>
     */
    private function frame(array $p): array
    {
        $out = [];
        $canvas = Data::bool($p, 'canvas_mode');
        $hidden = array_values(array_filter(['header', 'footer'], static fn (string $k): bool => $canvas || Data::bool($p, 'hide_' . $k)));
        $own = '';
        foreach ($canvas ? [Data::str($p, 'template'), 'entry:' . Data::str($p, 'type'), in_array(Data::str($p, 'type'), ['page', 'post'], true) ? Data::str($p, 'type') : 'entry'] : [] as $name) {
            $own = $own !== '' || $name === '' || $this->store->get('template', $name) === null ? $own : $name;
        }
        if ($own !== '' && !str_contains(Data::str($this->store->get('template', $own) ?? [], 'template'), 'canvas')) {
            $out[] = "canvas_mode hides the header and the footer, but this page uses the site's own template \"$own\", which does not look at canvas and may keep its margins. Add the class miolo--canvas next to miolo when canvas is true, with template_save";
        }
        $layout = Data::str($this->store->get('template', 'layout') ?? [], 'template');
        if (count($hidden) === 1 && $layout !== '' && !str_contains($layout, 'show_' . $hidden[0])) {
            $out[] = "this site has its own layout template, and it does not use show_{$hidden[0]}: the {$hidden[0]} stays visible. Wrap it in {% if show_{$hidden[0]} %} with template_save, or hide both";
        }
        if (in_array('footer', $hidden, true) && ($this->settings->bool('consent.enabled') || $this->settings->str('privacy.policy_path') !== '')) {
            $out[] = 'without the footer this page has no link to the privacy policy nor to the cookie choices. If it collects data, link the policy in the text or in the consent of the form';
        }

        return $out;
    }

    public function url(string $path): string
    {
        return $this->config->page($path);
    }

    /** Situação de uma entrada, como o agente e o painel a veem. */
    public function status(StoredObject $o): string
    {
        return $o->trashed ? 'trashed' : Data::toStr($this->db->value('SELECT status FROM {entries} WHERE object_id = ?', [$o->id]), 'draft');
    }

    /** @return array<string, mixed> */
    public function describe(StoredObject $o, Revision $r, bool $full = true): array
    {
        $p = $r->payload;
        $terms = [];
        foreach (Data::map($p, 'terms') as $tax => $ids) {
            foreach (is_array($ids) ? $ids : [] as $id) {
                $t = $this->terms->find(Data::toStr($id));
                if ($t !== null) {
                    $terms[$tax][] = $t['slug'];
                }
            }
        }
        $out = [
            'id' => $o->publicId, 'type' => Data::str($p, 'type'), 'title' => Data::str($p, 'title'), 'path' => Data::str($p, 'path'), 'url' => $this->url(Data::str($p, 'path')), 'status' => $this->status($o),
            'revision' => $r->publicId, 'visibility' => Data::str($p, 'visibility', 'public'),
        ];
        if ($full) {
            $out += array_filter([
                'fields' => Data::map($p, 'fields'), 'terms' => $terms, 'seo' => Data::map($p, 'seo'), 'groups' => Data::strings($p, 'groups'), 'parent' => $p['parent'] ?? null, 'template' => $p['template'] ?? null,
                'theme_variant' => $p['theme_variant'] ?? null, 'page_style' => Data::map($p, 'page_style'), 'hide_header' => $p['hide_header'] ?? null, 'hide_footer' => $p['hide_footer'] ?? null, 'canvas_mode' => $p['canvas_mode'] ?? null, 'published_at' => $p['published_at'] ?? null,
            ], static fn (mixed $v): bool => $v !== null && $v !== []) + ['blocks' => Data::maps($p, 'blocks')];
        }

        return $out;
    }

    public static function isId(string $s): bool
    {
        return Ids::isUlid($s);
    }
}
