<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Queue\Queue;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;

/** A Casa Aroeira inteira, do pedido à página: conteúdo, SEO, prévia, cache e listagens. */
final class SiteBuildTest extends IntegrationTestCase
{
    private const PAGES = ['/', '/a-casa', '/como-chegar', '/duvidas', '/contato', '/quartos', '/quartos/quarto-ipe', '/quartos/quarto-araucaria', '/blog', '/blog/festa-do-pinhao'];

    private static CasaAroeira $casa;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$casa = CasaAroeira::build(self::$site);
    }

    /** @return array<string, string> página => corpo guardado */
    private function cached(): array
    {
        $out = [];
        foreach (self::PAGES as $p) {
            $f = $this->file($p);
            if ($f !== null) {
                $out[$p] = $f;
            }
        }

        return $out;
    }

    private function file(string $path): ?string
    {
        clearstatcache();
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$site->paths->storage('paginas'), \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            if ($f->isFile() && str_contains((string) file_get_contents($f->getPathname()), '<link rel="canonical" href="https://casa.example' . Text::address($path) . '"')) {
                return $f->getPathname();
            }
        }

        return null;
    }

    public function testEveryPageOpens(): void
    {
        $b = new Browser(self::$site);
        foreach (self::PAGES as $p) {
            $b->get(Text::address($p), [], false);
            self::assertSame(200, $b->status(), $p . "\n" . mb_substr($b->text(), 0, 400));
            self::assertSame(1, substr_count($b->body(), '<h1'), "um título principal em $p");
            self::assertDoesNotMatchRegularExpression('/\b(site|error|ui)\.[a-z_]+/', $b->text(), "texto sem tradução em $p");
            self::assertStringNotContainsString(' style=', $b->body(), $p);
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $b->body(), $p);
        }
    }

    public function testHomeListsRoomsByPrice(): void
    {
        $t = (new Browser(self::$site))->get('/')->text();
        self::assertLessThan(strpos($t, 'Quarto Araucária'), strpos($t, 'Quarto Ipê'));
        self::assertStringNotContainsString('Quarto Jequitibá', $t, 'limite de três na página inicial');
        self::assertStringContainsString('R$', $t);
    }

    public function testPublishingARoomRefreshesItsPageAndTheListingsAndNothingElse(): void
    {
        $b = new Browser(self::$site);
        self::$site->get(PageCache::class)->clear();
        foreach (self::PAGES as $p) {
            $b->get($p);
        }
        $before = $this->cached();
        self::assertSame(self::PAGES, array_keys($before), 'todas as páginas públicas ficam prontas em arquivo');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Reajuste']), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => self::$casa->entries['/quartos/quarto-ipe'], 'fields' => ['diaria' => 395]]);
        self::assertCount(count(self::PAGES), $this->cached(), 'editar no pacote não mexe no que está no ar');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::$site->get(Queue::class)->work(5);
        $gone = array_values(array_diff(self::PAGES, array_keys($this->cached())));
        self::assertSame(['/', '/quartos', '/quartos/quarto-ipe'], $gone);
        self::assertStringContainsString('395', $b->get('/quartos')->text());
        self::assertStringContainsString('395', $b->get('/')->text());
    }

    public function testRenamingAMenuPageRefreshesEveryPageThatShowsIt(): void
    {
        $b = new Browser(self::$site);
        $b->get('/duvidas');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Título']), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => self::$casa->entries['/contato'], 'title' => 'Fale com a gente']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('Fale com a gente', $b->get('/duvidas')->text(), 'o menu usa o título da página');
    }

    public function testPreviewShowsTheChangesetWithoutTouchingTheLiveSite(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Nova abertura']), 'changeset_id');
        self::$site->ok('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => self::$casa->entries['/'], 'ops' => [['op' => 'set', 'block' => 'abertura', 'path' => 'props.title', 'value' => 'Inverno na serra']]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'quarto', 'title' => 'Quarto Novo', 'fields' => ['diaria' => 100, 'hospedes' => 2]]);
        $p = self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']);
        $guest = new Browser(self::$site);
        $guest->get(Data::str($p, 'url'));
        self::assertStringContainsString('Inverno na serra', $guest->text());
        self::assertStringContainsString('noindex', $guest->header('X-Robots-Tag'));
        self::assertStringContainsString('no-store', $guest->header('Cache-Control'));
        self::assertStringContainsString('Quarto Novo', $guest->get('/quartos/quarto-novo')->text(), 'a prévia continua ao navegar');
        self::assertSame(404, (new Browser(self::$site))->get('/quartos/quarto-novo')->status());
        self::assertStringNotContainsString('Inverno na serra', (new Browser(self::$site))->get('/')->text());
        $guest->get('/_ap/previa/sair');
        self::assertStringNotContainsString('Inverno na serra', $guest->get('/')->text());
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        self::assertStringNotContainsString('Inverno na serra', (new Browser(self::$site))->get(Data::str($p, 'url'))->text(), 'o link morre com o pacote');
    }

    public function testSearchEngineData(): void
    {
        $b = new Browser(self::$site);
        $titles = $descriptions = [];
        foreach (self::PAGES as $p) {
            $html = $b->get($p)->body();
            self::assertSame(1, preg_match('#<title>([^<]+)</title>#', $html, $m), $p);
            $titles[] = $m[1];
            self::assertSame(1, preg_match('#<meta name="description" content="([^"]{20,})"#', $html, $m), "descrição em $p");
            $descriptions[] = $m[1];
            self::assertStringContainsString('<link rel="canonical" href="https://casa.example' . Text::address($p) . '"', $html);
            foreach (['og:title', 'og:url', 'og:type', 'og:site_name', 'og:locale'] as $k) {
                self::assertStringContainsString('property="' . $k . '"', $html, "$k em $p");
            }
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            foreach ($m[1] as $json) {
                $d = Json::map($json);
                self::assertSame('https://schema.org', $d['@context'], $p);
                self::assertNotSame('', Data::str($d, '@type'), $p);
            }
            self::assertStringContainsString('<html lang="pt-BR">', $html);
        }
        self::assertCount(count(self::PAGES), array_unique($titles), 'títulos únicos');
        self::assertCount(count(self::PAGES), array_unique($descriptions), 'descrições únicas');
        self::assertStringContainsString('"HotelRoom"', $b->get('/quartos/quarto-ipe')->body());
        self::assertStringContainsString('"FAQPage"', $b->get('/duvidas')->body());
        self::assertStringContainsString('"LodgingBusiness"', $b->get('/')->body());
        $map = $b->get('/sitemap.xml');
        $x = simplexml_load_string($map->body());
        self::assertNotFalse($x);
        $locs = [];
        foreach ($x->url as $u) {
            $locs[] = str_replace('https://casa.example', '', (string) $u->loc);
        }
        self::assertSame([], array_values(array_diff(array_map(Text::address(...), self::PAGES), $locs)), 'todas as páginas no mapa do site');
        self::assertStringContainsString('Sitemap: https://casa.example/sitemap.xml', $b->get('/robots.txt')->body());
        $feed = simplexml_load_string($b->get('/feed.xml')->body());
        self::assertNotFalse($feed);
        self::assertSame('Festa do pinhão', (string) $feed->channel->item[0]->title);
    }

    public function testOneAddressPerPage(): void
    {
        $b = new Browser(self::$site);
        $b->ip = '198.51.100.9';
        foreach (['/A-Casa/', '/a-casa', '/A-CASA'] as $p) {
            self::assertSame([301, '/a-casa/'], [$b->get($p, [], false)->status(), $b->header('Location')], $p);
        }
    }

    public function testSiteSearch(): void
    {
        $b = new Browser(self::$site);
        self::assertStringContainsString('Festa do pinhão', $b->get('/busca?q=pinh%C3%A3o')->text());
        self::assertStringContainsString('noindex', $b->body());
        $b->get('/busca?q=' . rawurlencode('"><script>alert(1)</script>'));
        self::assertStringNotContainsString('<script>alert', $b->body());
    }

    public function testOverviewAndDiagnosisGuideAnAgent(): void
    {
        $o = self::$site->ok('site_overview');
        self::assertContains('quarto', array_column(Data::maps($o, 'types'), 'type'));
        self::assertArrayHasKey('principal', Data::map($o, 'menus'));
        self::assertContains('changeset_open', Data::strings($o, 'how_to_change_things'));
        $d = self::$site->ok('site_diagnose');
        self::assertNotContains('broken_links', array_column(Data::maps($d, 'content'), 'problem'), json_encode($d, JSON_UNESCAPED_UNICODE) ?: '');
        foreach (Data::maps($d, 'system') as $c) {
            self::assertStringNotContainsString('health.', Data::str($c, 'message') . Data::str($c, 'check'));
        }
    }
}
