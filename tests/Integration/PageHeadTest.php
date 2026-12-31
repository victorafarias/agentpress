<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** O que cada página diz aos buscadores, e o ícone da aba. */
final class PageHeadTest extends IntegrationTestCase
{
    /** @param array<string, mixed> $page */
    private static function publish(array $page): string
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page'] + $page + ['title' => 'Teste', 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']]]]), 'entry_id');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $id;
    }

    private static function html(string $path): string
    {
        return (new Browser(self::$site))->get($path)->body();
    }

    /** @return list<string> */
    private static function schemas(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(static fn (string $j): string => Data::str(Json::map($j), '@type'), $m[1]);
    }

    public function testRobotsAndCanonical(): void
    {
        self::publish(['path' => '/comum']);
        self::publish(['path' => '/fora', 'seo' => ['noindex' => true]]);
        self::publish(['path' => '/anuncio', 'seo' => ['noindex' => true, 'nofollow' => true]]);
        self::publish(['path' => '/sem-seguir', 'seo' => ['nofollow' => true]]);
        self::publish(['path' => '/copia', 'seo' => ['canonical' => '/comum']]);
        self::publish(['path' => '/de-outro', 'seo' => ['canonical' => 'https://outro.example/original?a=1&b=2']]);
        self::assertStringNotContainsString('name="robots"', self::html('/comum'));
        foreach (['/fora' => 'noindex', '/anuncio' => 'noindex, nofollow', '/sem-seguir' => 'nofollow'] as $path => $robots) {
            $h = self::html($path);
            self::assertStringContainsString('<meta name="robots" content="' . $robots . '">', $h);
            self::assertStringContainsString('<link rel="canonical" href="https://casa.example' . $path . '/">', $h, 'o endereço oficial também em página fora dos buscadores');
        }
        self::assertStringContainsString('<link rel="canonical" href="https://casa.example/comum/">', self::html('/copia'));
        self::assertStringContainsString('<meta property="og:url" content="https://casa.example/comum/">', self::html('/copia'));
        self::assertStringContainsString('<link rel="canonical" href="https://outro.example/original?a=1&amp;b=2">', self::html('/de-outro'));
        self::assertStringNotContainsString('rel="canonical"', self::html('/nada-aqui'));
        $map = self::html('/sitemap.xml');
        self::assertStringContainsString('/comum/<', $map);
        self::assertStringContainsString('/sem-seguir/<', $map);
        foreach (['/fora/<', '/anuncio/<', '/copia/<', '/de-outro/<'] as $x) {
            self::assertStringNotContainsString($x, $map);
        }
    }

    public function testTheCardOfASharedPageCanHaveItsOwnText(): void
    {
        $tags = static function (string $path): array {
            preg_match_all('#<meta (?:name|property)="((?:og|twitter):(?:title|description)|description)" content="([^"]*)">#', self::html($path), $m);

            return array_map(html_entity_decode(...), array_combine($m[1], $m[2]));
        };
        $search = ['title' => 'Quartos na serra', 'description' => 'Seis quartos com café da manhã.'];
        $id = self::publish(['path' => '/quartos', 'seo' => $search]);
        // Sem texto próprio, a página sai como sempre saiu.
        self::assertSame(['description' => $search['description'], 'og:title' => $search['title'], 'og:description' => $search['description']], $tags('/quartos'));

        $edit = static function (array $seo) use ($id): void {
            $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Cartão']), 'changeset_id');
            self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'seo' => $seo]);
            self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        };
        $edit(['social_description' => 'Vem "passar" o frio & o feriado aqui.']);
        self::assertSame(['description' => $search['description'], 'og:title' => $search['title'], 'og:description' => 'Vem "passar" o frio & o feriado aqui.', 'twitter:description' => 'Vem "passar" o frio & o feriado aqui.'], $tags('/quartos'), 'um não depende do outro');
        $edit(['social_title' => 'Vem pra serra']);
        self::assertSame(['og:title' => 'Vem pra serra', 'twitter:title' => 'Vem pra serra'], array_intersect_key($tags('/quartos'), ['og:title' => 1, 'twitter:title' => 1]));
        self::assertStringContainsString('<title>Quartos na serra', self::html('/quartos'), 'a busca continua com o dela');
        $edit(['social_title' => '', 'social_description' => null]);
        self::assertSame(['description' => $search['description'], 'og:title' => $search['title'], 'og:description' => $search['description']], $tags('/quartos'));
    }

    public function testStructuredDataOfThePage(): void
    {
        $app = ['@type' => 'SoftwareApplication', 'name' => 'Aroeira </script><script>alert(1)', 'offers' => ['@type' => 'Offer', 'price' => 10, 'priceCurrency' => 'BRL']];
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        $try = static fn (mixed $data, string $canonical = ''): string => Data::str(self::$site->call('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'X', 'path' => '/x', 'seo' => ['structured_data' => $data, 'canonical' => $canonical], 'blocks' => []])->data, 'error.details.problems.0.field', 'aceitou');
        self::assertSame('seo.structured_data.0.name', $try([$app]), 'HTML não entra');
        self::assertSame('seo.structured_data.0.@type', $try([['@type' => 'Organization', 'name' => 'Outra']]));
        self::assertSame('seo.structured_data.0.url', $try([['@type' => 'Product', 'url' => 'javascript:alert(1)']]));
        self::assertSame('seo.structured_data.0.__proto__', $try([['@type' => 'Product', '__proto__' => ['a' => 1]]]));
        self::assertSame('seo.canonical', $try([], 'javascript:alert(1)'));
        self::assertSame('seo.canonical', $try([], 'http://a.example/'));

        $app['name'] = 'Aroeira & filhos';
        $seo = ['structured_data' => [$app, ['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'Q?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'R.']]]]]];
        $faq = [['component' => 'core/faq', 'props' => ['items' => [['question' => 'Outra?', 'answer' => '<p>Sim.</p>']]]]];
        self::publish(['path' => '/aplicativo', 'seo' => $seo, 'blocks' => $faq]);
        $h = self::html('/aplicativo');
        self::assertSame(['WebPage', 'BreadcrumbList', 'SoftwareApplication', 'FAQPage'], self::schemas($h), 'as perguntas escritas valem no lugar das automáticas');
        self::assertStringContainsString('"name":"Aroeira \u0026 filhos"', $h);
        self::assertStringContainsString('"price":10', $h);

        $id = self::publish(['path' => '/aplicativo-anuncio', 'seo' => $seo + ['noindex' => true]]);
        self::assertSame([], self::schemas(self::html('/aplicativo-anuncio')), 'fora dos buscadores, sem dados, como antes');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'seo' => ['emit_schema_on_noindex' => true]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $h = self::html('/aplicativo-anuncio');
        self::assertContains('SoftwareApplication', self::schemas($h));
        self::assertStringContainsString('content="noindex"', $h);
        self::assertEquals($seo['structured_data'], Data::maps(self::$site->ok('content_get', ['entry_id' => $id]), 'seo.structured_data'));
    }

    private static function png(int $side): string
    {
        $im = imagecreatetruecolor(max(1, $side), max(1, $side));
        self::assertNotFalse($im);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    public function testTheIconOfTheTab(): void
    {
        $add = static fn (string $bytes, string $name): string => self::$site->get(MediaLibrary::class)->add($bytes, $name, 'Ícone', '', null, self::$site->actor())->publicId;
        $set = static fn (string $k, string $v): array => self::$site->ok('settings_update', ['settings' => [$k => $v]]);
        self::assertStringContainsString('<link rel="icon" type="image/svg+xml" href="/_ap/icone.svg">', self::html('/'));
        $png = $add(self::png(180), 'logo.png');
        $set('site.logo', $png);
        self::assertMatchesRegularExpression('#<link rel="icon" type="image/(png|webp)" href="[^"]*/media/[^"]+">#', self::html('/'), 'o logotipo, quando não há ícone');
        $svg = $add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>', 'marca.svg');
        $set('site.favicon', $svg);
        $h = self::html('/');
        self::assertMatchesRegularExpression('#<link rel="icon" type="image/svg\+xml" href="[^"]*/media/[^"]+\.svg">#', $h);
        self::assertStringNotContainsString('/_ap/icone.svg', $h);
        self::assertStringNotContainsString('apple-touch-icon', $h);

        $one = self::png(32);
        $ico = "\0\0\x01\0" . pack('v', 1) . "\x20\x20\0\0" . pack('vvVV', 1, 32, strlen($one), 22) . $one;
        $set('site.favicon', $id = $add($ico . '<?php echo 1;', 'favicon.ico'));
        self::assertSame(1, preg_match('#<link rel="icon" type="image/x-icon" href="[^"]*(/media/[^"]+\.ico)">#', self::html('/'), $m));
        self::assertStringEqualsFile(self::$site->paths->media() . substr($m[1], 6), $ico, 'só o ícone fica guardado');
        self::assertNotSame('', $id);
        $jpeg = imagecreatetruecolor(40, 40);
        self::assertNotFalse($jpeg);
        ob_start();
        imagejpeg($jpeg);
        $o = self::$site->call('settings_update', ['settings' => ['site.favicon' => $add((string) ob_get_clean(), 'foto.jpg')]]);
        self::assertSame('site.favicon', Data::str($o->data, 'error.details.problems.0.field', 'aceitou'));
        self::assertSame('invalid_settings', Data::str(self::$site->call('settings_update', ['settings' => ['site.favicon' => 'nao-existe']])->data, 'error.code'));
        $set('site.logo', '');
        $set('site.favicon', '');
        self::assertStringContainsString('/_ap/icone.svg', self::html('/'));
    }

    public function testCanvasLeavesOnlyTheBlocks(): void
    {
        $hero = [['component' => 'core/hero', 'props' => ['title' => 'Comece hoje', 'layout' => 'plain'], 'style' => ['width' => 'full']]];
        self::publish(['path' => '/tela', 'title' => 'Tela cheia', 'canvas_mode' => true, 'blocks' => $hero]);
        self::publish(['path' => '/sem-moldura', 'hide_header' => true, 'hide_footer' => true, 'blocks' => $hero]);
        $id = self::publish(['path' => '/tela-com-texto', 'title' => 'Com texto', 'canvas_mode' => true]);
        $h = self::html('/tela');
        self::assertStringContainsString('<article class="miolo miolo--canvas">', $h);
        foreach (['site-topo', 'site-rodape', 'artigo-topo'] as $x) {
            self::assertStringNotContainsString($x, $h);
        }
        self::assertSame(1, preg_match_all('/<h1[ >]/', $h));
        self::assertStringContainsString('<h1 class="so-leitor">Com texto</h1>', self::html('/tela-com-texto'), 'quem usa leitor de tela continua com um título');
        self::assertStringNotContainsString('miolo--canvas', self::html('/sem-moldura'), 'página sem moldura de antes não muda');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'canvas_mode' => false]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('site-topo', self::html('/tela-com-texto'));
        self::assertArrayNotHasKey('canvas_mode', self::$site->ok('content_get', ['entry_id' => $id]));

        // Um modelo próprio do site que não conhece a tela cheia: quem edita fica sabendo.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'page', 'template' => '<article class="miolo">{{ content() }}</article>']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        $r = self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'canvas_mode' => true]);
        self::assertStringContainsString('miolo--canvas', implode(' ', Data::strings($r, 'warnings')));
    }
}
