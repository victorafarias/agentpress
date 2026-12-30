<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\Entries;
use AgentPress\Content\EntrySearch;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Projector;
use AgentPress\Content\Redirects;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Content\Terms;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Http\Context;
use AgentPress\Http\Device;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Query;
use AgentPress\Support\Text;
use AgentPress\Theme\Color;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use AgentPress\Theme\TemplateFunctions;
use AgentPress\Theme\Themes;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** O site público: entradas, listagens, busca, página não encontrada, mapa do site e RSS. */
final class SiteController
{
    private const PER_PAGE = 12;
    /** Quem volta ao endereço de onde acabou de sair, dentro deste tempo, está indo e voltando. */
    private const BACK_SECONDS = 10;

    public function __construct(
        private readonly Context $ctx,
        private readonly Config $config,
        private readonly Db $db,
        private readonly Settings $settings,
        private readonly Translator $t,
        private readonly ObjectStore $store,
        private readonly Types $types,
        private readonly EntrySearch $search,
        private readonly Entries $entries,
        private readonly Redirects $redirects,
        private readonly Terms $terms,
        private readonly Renderer $renderer,
        private readonly TemplateFunctions $functions,
        private readonly Document $document,
        private readonly PageCache $cache,
        private readonly Preview $preview,
        private readonly Access $access,
        private readonly PageParts $parts,
        private readonly Themes $themes,
        private readonly Addresses $addresses,
        private readonly RateLimiter $limits,
        private readonly Isolation $isolation,
    ) {
    }

    public function page(): Response
    {
        $r = $this->ctx->request;
        $path = Text::path($this->ctx->path);
        $raw = rawurldecode((string) parse_url($r->getRequestUri(), PHP_URL_PATH));
        // Maiúsculas ou falta da barra no fim: um endereço só por página.
        $astray = Text::validPath($path) && $raw !== $this->config->href($path) && !str_contains($raw, 'index.php');
        $generation = $this->cache->generation();
        $changeset = $this->preview->open($r);
        $viewer = $this->access->viewer($r);
        // A regra por aparelho vem antes da página do mesmo endereço, e nada dali pode ficar guardado: a resposta não é a mesma para todos.
        $redirect = Text::validPath($path) ? $this->redirects->find($path) : null;
        $byDevice = $redirect !== null && $redirect['rules'] !== [];
        $found = $byDevice && $changeset === null ? $this->redirect($redirect) : null;
        $found ??= Text::validPath($path) ? $this->resolve($path, $redirect) : null;
        // Só depois de saber o que há ali: um redirecionamento leva direto ao destino, e o que não existe responde que não existe.
        $found = $astray && is_array($found) ? $this->official($path, $raw) ?? $found : $found;
        if ($found instanceof Response) {
            if ($changeset !== null) {
                // Quem revisa um redirecionamento chega ao destino ainda na prévia.
                $this->preview->keep($r, $found);
            }

            return $found;
        }
        [$html, $status, $state] = $found === null ? $this->notFound($path, $viewer, $changeset !== null) : $this->show($found, $path, $viewer, $changeset !== null);
        if ($changeset !== null) {
            $html = str_replace('</body>', $this->parts->previewBar($changeset, $state->errors) . '</body>', $html);
        }
        $res = new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => $this->parts->csp($r, $state)]);
        if ($changeset !== null) {
            $this->preview->keep($r, $res);

            return $res;
        }
        $cacheable = !$this->isolation->active() && $status === 200 && !$state->private && $viewer === null && $r->isMethod('GET') && !$byDevice && !$astray;
        $res->headers->set('Cache-Control', $cacheable ? 'public, max-age=0, must-revalidate' : 'no-store, private');
        if ($cacheable) {
            $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => (string) $res->headers->get('Content-Security-Policy'), 'Cache-Control' => 'public, max-age=0, must-revalidate',
                'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), browsing-topics=()'];
            if (Https::secure($r)) {
                $headers['Strict-Transport-Security'] = 'max-age=31536000';
            }
            $this->cache->put((string) $r->headers->get('Host'), $r->getRequestUri(), $status, $headers, $html, array_keys($state->tags), $generation);
        }

        return $res;
    }

    /**
     * Leva ao endereço oficial da página. Null: este navegador acabou de ser levado e voltou.
     *
     * Até a 0.9.5 o endereço oficial era o sem barra, e o redirecionamento de lá para cá ficava guardado no navegador para sempre.
     * Quem o tem guardado iria e voltaria até o navegador desistir. Para essa pessoa, a página abre no endereço em que ela está,
     * e site.ts acerta o que o navegador guardou.
     */
    private function official(string $path, string $raw): ?RedirectResponse
    {
        $r = $this->ctx->request;
        if (str_contains((string) $r->headers->get('User-Agent'), 'Mozilla/')) {
            // Contado aqui, e não em um cookie: quem ainda não respondeu ao aviso não recebe nenhum.
            $who = Https::ip($r) . '|' . $raw;
            if ($this->limits->seen('endereco', $who, self::BACK_SECONDS)) {
                return null;
            }
            $this->limits->hit('endereco', $who, 1, self::BACK_SECONDS);
        }

        // Permanente para os buscadores, mas nunca guardado: o navegador precisa perguntar para o servidor perceber a volta.
        return new RedirectResponse($this->config->href($path) . (strstr($r->getRequestUri(), '?') ?: ''), 301, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Leva quem visita ao destino do aparelho dele. Null: esta pessoa vê a página.
     *
     * @param array{target: string, status: int, preserve_query: bool, param_map: array<string, string>, rules: list<array{match: array{device: string}, to: string, status: int, param_map?: array<string, string>}>} $redirect
     */
    private function redirect(array $redirect): ?RedirectResponse
    {
        $r = $this->ctx->request;
        $go = Redirects::destination($redirect, Device::of((string) $r->headers->get('User-Agent')));
        if ($go === null) {
            return null;
        }
        $to = $this->addresses->link($go['to']);
        $query = (string) $r->getQueryString();
        // Os montados primeiro: um parâmetro da visita com o mesmo nome não toma o lugar do que o dono do site escreveu.
        $to = Query::add($to, Query::mapped($query, $go['param_map']));
        $res = new RedirectResponse($redirect['preserve_query'] ? Query::add($to, $query) : $to, $go['status']);
        if ($redirect['rules'] !== []) {
            $res->headers->set('Cache-Control', 'no-store, private');
            $res->setVary('User-Agent');
        }

        return $res;
    }

    /**
     * O que existe neste endereço, na ordem: página, busca, listagem de um tipo, redirecionamento e o destino dos itens sem página.
     *
     * @param array{target: string, status: int, preserve_query: bool, param_map: array<string, string>, rules: list<array{match: array{device: string}, to: string, status: int, param_map?: array<string, string>}>}|null $redirect
     *
     * @return array<string, mixed>|Response|null
     */
    private function resolve(string $path, ?array $redirect): array|Response|null
    {
        $entry = $this->entryAt($path);
        $type = $entry === null ? [] : $this->types->find(Data::str($entry['revision']->payload, 'type')) ?? [];
        if ($entry !== null && Types::hasPage($type)) {
            return ['kind' => 'entry'] + $entry;
        }
        $en = $this->settings->str('site.locale') === 'en';
        if ($path === ($en ? '/search' : '/busca')) {
            return ['kind' => 'search'];
        }
        $page = 1;
        $base = $path;
        if (preg_match('#^(.*)/' . ($en ? 'page' : 'pagina') . '/([1-9]\d{0,4})$#D', $path, $m) === 1) {
            [$base, $page] = [$m[1], (int) $m[2]];
        }
        foreach ($this->types->all() as $h => $t) {
            $at = Data::str($t, 'archive_path');
            if (($t['archive'] ?? false) !== true || $at === '') {
                continue;
            }
            if ($base === $at) {
                return ['kind' => 'archive', 'type' => $h, 'page' => $page, 'base' => $at, 'term' => null];
            }
            if (str_starts_with($base, $at . '/') && preg_match('#^/([a-z0-9_]+)/([a-z0-9-]+)$#D', substr($base, strlen($at)), $m) === 1) {
                $term = $this->terms->at($m[1], $m[2]);
                if ($term !== null && in_array($m[1], array_column(Data::maps($t, 'taxonomies'), 'handle'), true)) {
                    return ['kind' => 'archive', 'type' => $h, 'page' => $page, 'base' => $base, 'term' => ['taxonomy' => $m[1], 'slug' => $m[2], 'name' => $term['name']]];
                }
            }
        }

        return $redirect === null ? $this->elsewhere(Data::str($type, 'redirect_to'), $path) : $this->redirect($redirect);
    }

    /** O destino que o tipo deu aos itens sem página. Sem destino, ou se ele for o próprio endereço, não há nada ali. */
    private function elsewhere(string $to, string $path): ?RedirectResponse
    {
        if ($to === '' || Text::path(substr($to, 0, strcspn($to, '?#'))) === $path) {
            return null;
        }

        // Permanente para os buscadores, mas nunca guardado: o tipo pode voltar a ter páginas.
        return new RedirectResponse($this->addresses->link($to), 301, ['Cache-Control' => 'no-store, private']);
    }

    /** @return array{object: StoredObject, revision: Revision}|null */
    private function entryAt(string $path): ?array
    {
        $o = null;
        $overlay = $this->store->overlayId();
        if ($overlay !== null) {
            foreach ($this->store->stagedIn($overlay) as $r) {
                if (Data::str($r->payload, 'path') === $path && isset($r->payload['type']) && $r->operation === 'upsert') {
                    $o = $this->store->byId($r->objectId);
                    break;
                }
            }
        }
        $o ??= $this->entries->byPath($path);
        $rev = $o === null ? null : $this->store->visible($o);
        if ($o === null || $rev === null || $rev->operation !== 'upsert' || Data::str($rev->payload, 'path') !== $path) {
            return null;
        }

        return ['object' => $o, 'revision' => $rev];
    }

    /**
     * @param array<string, mixed> $f
     * @param array<string, mixed>|null $viewer
     *
     * @return array{string, int, PageState}
     */
    private function show(array $f, string $path, ?array $viewer, bool $preview): array
    {
        return match ($f['kind']) {
            'entry' => $this->entry($f['object'] instanceof StoredObject ? $f['object'] : throw new \LogicException(), $f['revision'] instanceof Revision ? $f['revision'] : throw new \LogicException(), $path, $viewer, $preview),
            'archive' => $this->archive($f, $path, $viewer, $preview),
            default => $this->searchPage($path, $viewer, $preview),
        };
    }

    /**
     * @param array<string, mixed>|null $viewer
     *
     * @return array{string, int, PageState}
     */
    private function entry(StoredObject $o, Revision $r, string $path, ?array $viewer, bool $preview): array
    {
        $p = $r->payload;
        $type = $this->types->find(Data::str($p, 'type')) ?? $this->types->get('page');
        $row = $this->db->row('SELECT published_at, updated_at FROM {entries} WHERE object_id = ?', [$o->id]) ?? [];
        $restricted = Data::str($p, 'visibility') === 'members';
        $allowed = !$restricted || (!$preview && $this->access->allows($viewer, Data::strings($p, 'groups')));
        // Sem acesso, o modelo recebe só o título: nada do conteúdo restrito chega a ser montado.
        $seen = $allowed ? $p : ['type' => $p['type'] ?? '', 'title' => $p['title'] ?? '', 'path' => $path, 'visibility' => 'members'];
        $state = $this->document->start(null, $viewer, $preview);
        $summary = $this->functions->summary($o->publicId, $seen, $type, Data::strOrNull($row, 'published_at')) + ['updated_at' => Clock::iso($row['updated_at'] ?? null)];
        $terms = [];
        foreach ($allowed ? Data::map($p, 'terms') : [] as $tax => $ids) {
            foreach (is_array($ids) ? $ids : [] as $id) {
                $t = is_string($id) ? $this->terms->find($id) : null;
                if ($t !== null) {
                    $terms[] = ['taxonomy' => $tax, 'slug' => $t['slug'], 'name' => $t['name'], 'url' => $this->config->href(Data::str($type, 'archive_path') . '/' . $tax . '/' . $t['slug'])];
                }
            }
        }
        $summary['terms'] = $terms;
        $state = $this->document->start($summary, $viewer, $preview);
        $state->look($p);
        $state->tag('entry:' . $o->publicId, 'content_type:' . Data::str($p, 'type'));
        if ($restricted) {
            $state->private = true;
        }
        $handle = Data::str($p, 'type');
        if (!$allowed) {
            $body = $this->renderer->template(['gate'], ['entry' => $summary, 'login' => $this->access->loginUrl($path), 'member' => $viewer]);
            $meta = ['title' => Data::str($p, 'title'), 'path' => $path, 'noindex' => true];

            return [$this->document->html($body, null, $meta, $state, $handle), 403, $state];
        }
        $names = array_values(array_filter([Data::str($p, 'template'), 'entry:' . $handle, in_array($handle, ['page', 'post'], true) ? $handle : 'entry']));
        // Os blocos são montados antes do modelo, e um deles pode perguntar como o cabeçalho fica nesta página.
        $state->templates = $names;
        $blocks = $this->renderer->blocks(Data::maps($p, 'blocks'));
        // Toda página precisa de um título principal: se nenhum bloco traz um, o modelo mostra o da entrada.
        $body = $this->renderer->template($names, ['entry' => $summary, 'show_title' => stripos($blocks, '<h1') === false, 'archive' => ['url' => Data::str($type, 'archive_path') === '' ? '' : $this->config->href(Data::str($type, 'archive_path')), 'title' => Data::str($type, 'label_plural')]], $blocks);
        $meta = ['title' => Data::str($p, 'title'), 'path' => $path, 'noindex' => $restricted, 'published_at' => $row['published_at'] ?? null, 'updated_at' => $row['updated_at'] ?? null, 'description' => $summary['summary']];

        return [$this->document->html($body, $p, $meta, $state, $handle), 200, $state];
    }

    /**
     * @param array<string, mixed> $f
     * @param array<string, mixed>|null $viewer
     *
     * @return array{string, int, PageState}
     */
    private function archive(array $f, string $path, ?array $viewer, bool $preview): array
    {
        $type = $this->types->get(Data::str($f, 'type'));
        $page = Data::int($f, 'page', 1);
        $base = Data::str($f, 'base');
        $term = is_array($f['term'] ?? null) ? Data::toMap($f['term']) : null;
        $state = $this->document->start(null, $viewer, $preview);
        $sort = Data::map($type, 'sort');
        $l = $this->functions->listing([
            'type' => $type['handle'], 'limit' => self::PER_PAGE, 'page' => $page, 'sort' => Data::str($sort, 'by', 'title'), 'direction' => Data::str($sort, 'direction', 'asc'),
            'terms' => $term === null ? [] : [Data::str($term, 'taxonomy') => Data::str($term, 'slug')],
        ]);
        if ($l['items'] === [] && $page > 1) {
            return $this->notFound($path, $viewer, $preview);
        }
        $pages = (int) ceil($l['total'] / self::PER_PAGE);
        $word = $this->settings->str('site.locale') === 'en' ? 'page' : 'pagina';
        $at = static fn (int $n): string => $n === 1 ? $base : "$base/$word/$n";
        $title = $term === null ? Data::str($type, 'label_plural') : Data::str($term, 'name');
        $handle = Data::str($type, 'handle');
        $body = $this->renderer->template(['archive:' . $handle, 'archive'], [
            'title' => $title, 'description' => $term === null ? Data::str($type, 'description') : '', 'type' => $handle, 'items' => $l['items'], 'total' => $l['total'],
            'pager' => ['page' => $page, 'pages' => $pages, 'previous' => $page > 1 ? $this->config->href($at($page - 1)) : '', 'next' => $page < $pages ? $this->config->href($at($page + 1)) : ''],
        ]);
        // Lista sem descrição própria: os primeiros títulos dizem melhor o que há nela do que uma frase genérica.
        $about = $term === null ? Data::str($type, 'description') : '';
        $about = $about !== '' ? $about : Text::excerpt($title . ': ' . implode(', ', array_map(static fn (array $i): string => Data::str($i, 'title'), $l['items'])), 155);
        $meta = ['title' => $title . ($page > 1 ? ' (' . $page . ')' : ''), 'path' => $at($page), 'description' => $about, 'prev' => $page > 1 ? $at($page - 1) : '', 'next' => $page < $pages ? $at($page + 1) : '', 'noindex' => $l['total'] === 0];

        return [$this->document->html($body, null, $meta, $state, 'archive'), 200, $state];
    }

    /**
     * @param array<string, mixed>|null $viewer
     *
     * @return array{string, int, PageState}
     */
    private function searchPage(string $path, ?array $viewer, bool $preview): array
    {
        $q = Text::clean($this->ctx->query('q'), 100);
        $state = $this->document->start(null, $viewer, $preview);
        $state->private = $q !== '';
        $items = [];
        $total = 0;
        if (mb_strlen($q) >= 2) {
            $r = $this->search->find(['query' => $q, 'statuses' => ['published'], 'visibility' => 'public', 'not_types' => $this->types->pageless()], 30);
            $total = $r['total'];
            foreach ($r['rows'] as $row) {
                $o = $this->store->byId(Data::int($row, 'id'));
                $rev = $o === null ? null : $this->store->visible($o);
                $def = $this->types->find(Data::str($row, 'type_handle'));
                if ($rev !== null && $def !== null && Data::str($rev->payload, 'visibility') !== 'members') {
                    $items[] = $this->functions->summary(Data::str($row, 'public_id'), $rev->payload, $def, Data::strOrNull($row, 'published_at'));
                }
            }
        }
        $body = $this->renderer->template(['search'], ['query' => $q, 'items' => $items, 'total' => $total]);

        return [$this->document->html($body, null, ['title' => $this->t->t('site.search', [], $this->settings->str('site.locale')), 'path' => $path, 'noindex' => true], $state, 'search'), 200, $state];
    }

    /**
     * @param array<string, mixed>|null $viewer
     *
     * @return array{string, int, PageState}
     */
    private function notFound(string $path, ?array $viewer, bool $preview): array
    {
        $state = $this->document->start(null, $viewer, $preview);
        $body = $this->renderer->template(['not_found'], ['path' => $path]);

        return [$this->document->html($body, null, ['title' => $this->t->t('site.not_found', [], $this->settings->str('site.locale')), 'path' => $path, 'noindex' => true], $state, 'not-found'), 404, $state];
    }

    #[Route('GET', '/_ap/previa/sair')]
    public function leavePreview(): Response
    {
        $r = new RedirectResponse($this->config->basePath() . '/', 303);
        $this->preview->leave($this->ctx->request, $r);

        return $r;
    }

    /** Ícone da aba: a inicial do site nas cores do tema, enquanto não há um logotipo em SVG. */
    #[Route('GET', '/_ap/icone.svg')]
    public function icon(): Response
    {
        $c = Data::map($this->themes->current(), 'color');
        $letter = mb_strtoupper(mb_substr(trim($this->settings->str('site.name')), 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="' . (Color::normalize(Data::str($c, 'primary')) ?? '#2f5d45') . '"/><text x="32" y="45" font-family="Georgia,serif" font-size="38" font-weight="600" text-anchor="middle" fill="' . (Color::normalize(Data::str($c, 'on_primary')) ?? '#ffffff') . '">' . htmlspecialchars($letter, ENT_XML1) . '</text></svg>';

        return new Response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    #[Route('GET', '/robots.txt')]
    public function robots(): Response
    {
        $b = $this->config->basePath();
        $index = $this->settings->bool('seo.index');

        return new Response("User-agent: *\n" . ($index ? "Disallow: $b/painel\nDisallow: $b/_ap/\nAllow: $b/\n" : "Disallow: /\n") . ($index ? "\nSitemap: " . $this->config->url() . "/sitemap.xml\n" : ''), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    #[Route('GET', '/sitemap.xml')]
    public function sitemap(): Response
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $add = function (string $path, ?string $at) use (&$x): void {
            $x .= '<url><loc>' . htmlspecialchars($this->config->page($path), ENT_XML1) . '</loc>' . ($at === null ? '' : '<lastmod>' . Clock::iso($at) . '</lastmod>') . '</url>';
        };
        if ($this->settings->bool('seo.index')) {
            $pageless = $this->types->pageless();
            foreach ($this->db->rows("SELECT e.path, e.type_handle, e.updated_at, (r.payload LIKE '%noindex%' OR r.payload LIKE '%canonical%') AS maybe, r.payload FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.status = 'published' AND e.visibility = 'public' ORDER BY e.updated_at DESC LIMIT 20000") as $r) {
                $seo = Data::int($r, 'maybe') === 1 ? Data::map(\AgentPress\Support\Json::map($r['payload']), 'seo') : [];
                // Página cujo endereço oficial é outro também fica de fora: o mapa lista só os oficiais.
                $canonical = Data::str($seo, 'canonical');
                if (str_starts_with($canonical, $this->config->url() . '/')) {
                    $canonical = substr($canonical, strlen($this->config->url()));
                }
                if (in_array($r['type_handle'], $pageless, true) || Data::bool($seo, 'noindex') || ($canonical !== '' && Text::path($canonical) !== Data::str($r, 'path'))) {
                    continue;
                }
                $add(Data::str($r, 'path'), Data::str($r, 'updated_at'));
            }
            foreach ($this->types->all() as $h => $t) {
                $at = Data::str($t, 'archive_path');
                $last = $at === '' ? null : $this->db->value("SELECT MAX(updated_at) FROM {entries} WHERE type_handle = ? AND status = 'published' AND visibility = 'public'", [$h]);
                if (is_string($last) && $this->db->value('SELECT 1 FROM {entries} WHERE path_hash = ?', [Projector::pathHash($at)]) === null) {
                    $add($at, $last);
                }
            }
        }

        return new Response($x . '</urlset>', 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=600']);
    }

    #[Route('GET', '/feed.xml')]
    public function feed(): Response
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES);
        $s = $this->document->start(null, null, false);
        unset($s);
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>' . $e($this->settings->str('site.name')) . '</title><link>' . $e($this->config->url()) . '/</link><description>'
            . $e($this->settings->str('site.description')) . '</description><language>' . $e(strtolower($this->settings->str('site.locale'))) . '</language><atom:link href="' . $e($this->config->url()) . '/feed.xml" rel="self" type="application/rss+xml"/>';
        foreach (in_array('post', $this->types->pageless(), true) ? [] : $this->functions->entries(['type' => 'post', 'sort' => 'published_at', 'direction' => 'desc', 'limit' => 30]) as $p) {
            $url = $e($this->config->page(Data::str($p, 'path')));
            $x .= '<item><title>' . $e(Data::str($p, 'title')) . '</title><link>' . $url . '</link><guid isPermaLink="false">' . $e(Data::str($p, 'id')) . '</guid><pubDate>' . Clock::parse(Data::str($p, 'published_at', 'now'))->format(DATE_RSS) . '</pubDate><description>' . $e(Data::str($p, 'summary')) . '</description></item>';
        }

        return new Response($x . '</channel></rss>', 200, ['Content-Type' => 'application/rss+xml; charset=utf-8', 'Cache-Control' => 'public, max-age=600']);
    }
}
