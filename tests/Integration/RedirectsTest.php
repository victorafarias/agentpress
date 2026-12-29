<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Content\Projector;
use AgentPress\Http\Device;
use AgentPress\Mcp\Outcome;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Redirecionamento por aparelho, com os parâmetros da campanha, sem o cache servir a resposta de um para o outro. */
final class RedirectsTest extends IntegrationTestCase
{
    private const ANDROID = 'Mozilla/5.0 (Linux; Android 16; Pixel 9) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36';
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 19_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Mobile/15E148 Safari/604.1';
    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    private const PLAY = 'https://play.google.com/store/apps/details?id=br.exemplo.app';
    private const APPLE = 'https://apps.apple.com/br/app/exemplo/id123';
    private const STORES = [['match' => ['device' => 'android'], 'to' => self::PLAY], ['match' => ['device' => 'ios'], 'to' => self::APPLE]];

    /** @return array{int, string} situação e destino */
    private static function visit(string $path, string $agent = self::DESKTOP): array
    {
        $b = new Browser(self::$site);
        $b->agent = $agent;
        $b->get($path, [], false);

        return [$b->status(), $b->header('Location')];
    }

    /** @param array<string, mixed> $entry */
    private static function page(string $path, array $entry = []): string
    {
        $cs = self::open();
        $id = Data::str(self::$site->ok('content_create', $entry + ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página ' . $path, 'path' => $path, 'blocks' => []]), 'entry_id');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $id;
    }

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Página', 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function code(Outcome $o): string
    {
        return Data::str($o->data, 'error.code', 'sem erro');
    }

    /** @return iterable<string, array{string, string}> */
    public static function agents(): iterable
    {
        yield 'Android' => [self::ANDROID, 'android'];
        yield 'iPhone' => [self::IPHONE, 'ios'];
        yield 'iPad antigo' => ['Mozilla/5.0 (iPad; CPU OS 12_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.1 Mobile/15E148 Safari/604.1', 'ios'];
        yield 'Instagram no iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 19_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/22B83 Instagram 400.0', 'ios'];
        yield 'Instagram no Android' => ['Mozilla/5.0 (Linux; Android 15; SM-S921B; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/143.0 Mobile Safari/537.36 Instagram 400.0', 'android'];
        yield 'tablet Android' => ['Mozilla/5.0 (Linux; Android 15; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0 Safari/537.36', 'android'];
        yield 'Windows' => [self::DESKTOP, 'desktop'];
        yield 'Mac, ou iPad novo' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/19.1 Safari/605.1.15', 'desktop'];
        yield 'Windows Phone' => ['Mozilla/5.0 (Windows Phone 10.0; Android 6.0.1; Microsoft; Lumia 950) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/52 Mobile Safari/537.36 Edge/15', 'mobile'];
        yield 'KaiOS' => ['Mozilla/5.0 (Mobile; Nokia_8110_4G; rv:48.0) Gecko/48.0 Firefox/48.0 KAIOS/2.5', 'mobile'];
        yield 'robô' => ['WhatsApp/2.23', 'desktop'];
        yield 'vazio' => ['', 'desktop'];
    }

    #[DataProvider('agents')]
    public function testDeviceIsReadFromTheUserAgent(string $agent, string $device): void
    {
        self::assertSame($device, Device::of($agent));
    }

    public function testEachDeviceGoesToItsStoreWithTheCampaign(): void
    {
        $r = self::$site->ok('redirect_save', ['from' => '/baixar', 'to' => 'https://app.exemplo.com.br/entrar?origem=site#inicio', 'rules' => [...self::STORES, ['match' => ['device' => 'mobile'], 'to' => '/outros-celulares', 'status' => 307]]]);
        self::assertSame(['/baixar', false, true], [$r['from'], $r['permanent'], $r['preserve_query']]);
        self::assertStringContainsString('/outros-celulares, which does not exist', Json::encode($r['warnings'] ?? null));
        $q = '?utm_source=instagram&utm_campaign=volta%20%C3%A0s%20aulas&fbclid=a.b-c&gclid=1';
        self::assertSame([302, self::PLAY . '&fbclid=a.b-c&gclid=1&utm_campaign=volta%20%C3%A0s%20aulas&utm_source=instagram'], self::visit('/baixar' . $q, self::ANDROID));
        self::assertSame([302, self::APPLE . '?fbclid=a.b-c&gclid=1&utm_campaign=volta%20%C3%A0s%20aulas&utm_source=instagram'], self::visit('/baixar' . $q, self::IPHONE));
        self::assertSame([302, 'https://app.exemplo.com.br/entrar?origem=site&utm_source=x#inicio'], self::visit('/baixar?utm_source=x&origem=fora'), 'o que o destino já define não é trocado');
        self::assertSame([307, '/outros-celulares'], self::visit('/baixar', 'Mozilla/5.0 (Mobile; Nokia_8110_4G; rv:48.0) Gecko/48.0 KAIOS/2.5'));
        self::assertSame([302, self::PLAY], self::visit('/baixar', self::ANDROID));
        // Um parâmetro não abre outro cabeçalho nem outro endereço, e o link de uma prévia não vaza.
        self::assertSame([302, self::APPLE . '?a=b%20Set-Cookie%3A%20x%3D1'], self::visit('/baixar?a=b%20Set-Cookie:%20x=1&previa=segredo', self::IPHONE));
        // Ninguém pode guardar a resposta de um aparelho para outro.
        $b = new Browser(self::$site);
        $b->agent = self::ANDROID;
        $b->get('/baixar', [], false);
        self::assertStringContainsString('no-store', $b->header('Cache-Control'));
        self::assertSame('User-Agent', $b->header('Vary'));
    }

    public function testPageServesWhoeverNoRuleTakesAndNeverComesFromTheCache(): void
    {
        self::page('/aplicativo');
        $cached = self::$site->paths->storage('paginas') . '/??/*.html';
        array_map(unlink(...), glob($cached) ?: []);
        self::assertSame(200, self::visit('/aplicativo/')[0]);
        self::assertCount(1, glob($cached) ?: [], 'sem regra, a página fica pronta em arquivo');
        self::assertSame('redirect_over_page', self::code(self::$site->call('redirect_save', ['from' => '/aplicativo', 'to' => '/x'])));
        self::assertSame('redirect_rules_over_page', self::code(self::$site->call('redirect_save', ['from' => '/aplicativo', 'to' => '/x', 'rules' => self::STORES])));
        $r = self::$site->ok('redirect_save', ['from' => '/aplicativo', 'rules' => self::STORES]);
        self::assertSame('see the page published at /aplicativo', $r['other_devices']);
        self::assertArrayNotHasKey('warnings', $r);
        self::assertSame([], glob($cached), 'a página pronta de antes da regra não pode atender o celular');
        self::assertSame(302, self::visit('/aplicativo/', self::ANDROID)[0]);
        $b = new Browser(self::$site);
        $b->agent = self::DESKTOP;
        self::assertSame(200, $b->get('/aplicativo/', [], false)->status());
        self::assertStringContainsString('no-store', $b->header('Cache-Control'), 'uma CDN não pode guardar a página do computador e dá-la ao celular');
        self::assertSame([], glob($cached));
        self::assertSame(302, self::visit('/aplicativo/', self::IPHONE)[0]);

        // Publicar a página de novo não apaga as regras, e mudar o endereço dela as mantém no antigo.
        $id = self::$site->get(\AgentPress\Content\Entries::class)->byPath('/aplicativo')->publicId ?? '';
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'title' => 'Baixe']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(302, self::visit('/aplicativo/', self::ANDROID)[0]);
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'path' => '/app']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame([302, self::PLAY], self::visit('/aplicativo/', self::ANDROID));
        self::assertSame([302, '/app/'], self::visit('/aplicativo/'));
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'path' => '/aplicativo']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame([200, ''], self::visit('/aplicativo/'));
        self::assertSame([302, self::PLAY], self::visit('/aplicativo/', self::ANDROID));

        // Sem a regra, volta tudo ao normal.
        self::$site->ok('redirect_save', ['from' => '/aplicativo', 'to' => '']);
        self::assertSame(200, self::visit('/aplicativo/', self::ANDROID)[0]);
    }

    public function testThePreviewShowsThePageInsteadOfLeavingIt(): void
    {
        self::page('/teste-previa');
        self::$site->ok('redirect_save', ['from' => '/teste-previa', 'rules' => [['match' => ['device' => 'desktop'], 'to' => self::APPLE]]]);
        $cs = self::open();
        $id = self::$site->get(\AgentPress\Content\Entries::class)->byPath('/teste-previa')->publicId ?? '';
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'title' => 'Em revisão']);
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/teste-previa']), 'url');
        self::assertSame(200, (new Browser(self::$site))->get($url, [], false)->status());
        self::assertSame(302, self::visit('/teste-previa')[0]);
    }

    public function testRedirectsFromBeforeStayTheSame(): void
    {
        // Como a versão anterior gravava: sem as colunas novas.
        self::db()->exec('INSERT INTO {redirects} (source_hash, source_path, target, status_code, is_auto, created_at) VALUES (?, ?, ?, 301, 0, ?)', [Projector::pathHash('/antigo'), '/antigo', '/novo-lugar', Clock::sql()]);
        self::page('/novo-lugar');
        self::assertSame([301, '/novo-lugar/'], self::visit('/antigo?utm_source=x'), 'continua sem repassar parâmetros');
        self::assertSame([301, '/novo-lugar/'], self::visit('/antigo', self::ANDROID));
        // A chamada de sempre continua valendo, com a mesma resposta e os mesmos códigos.
        $r = self::$site->ok('redirect_save', ['from' => '/a', 'to' => '/novo-lugar', 'permanent' => true]);
        self::assertSame(['/a', '/novo-lugar'], [$r['from'], $r['to']]);
        self::assertSame([301, '/novo-lugar/'], self::visit('/a'));
        self::$site->ok('redirect_save', ['from' => '/b', 'to' => 'https://example.com/', 'permanent' => false, 'preserve_query' => false]);
        self::assertSame([302, 'https://example.com/'], self::visit('/b?utm_source=x'));
        self::assertSame([301, '/novo-lugar/?utm_source=x'], self::visit('/a?utm_source=x'), 'nos novos, os parâmetros vão junto');
        self::assertTrue(self::$site->ok('redirect_save', ['from' => '/b', 'to' => ''])['removed']);
        self::assertSame(404, self::visit('/b')[0]);
        // Corrente: quem aponta para um endereço com regras para nele, porque é ele que decide.
        self::$site->ok('redirect_save', ['from' => '/c', 'to' => '/d']);
        self::$site->ok('redirect_save', ['from' => '/d', 'to' => '/novo-lugar', 'rules' => self::STORES]);
        self::assertSame('/d', self::visit('/c')[1]);
        self::$site->ok('redirect_save', ['from' => '/e', 'to' => '/c']);
        self::assertSame('/d', self::visit('/e')[1]);
    }

    public function testMistakesAndLoopsAreExplained(): void
    {
        $rule = static fn (string $d, string $to, int $s = 302): array => ['match' => ['device' => $d], 'to' => $to, 'status' => $s];
        foreach ([
            'nunca usada' => [['rules' => [$rule('mobile', '/x'), $rule('ios', '/y')], 'to' => '/z'], 'never used'], 'repetida' => [['rules' => [$rule('ios', '/x'), $rule('ios', '/y')], 'to' => '/z'], 'never used'],
            'permanente com regra' => [['rules' => [$rule('ios', '/x')], 'to' => '/z', 'permanent' => true], 'leave permanent out'], 'destino vazio' => [['rules' => [$rule('ios', '')], 'to' => '/z'], 'full https:// address'], 'esquema perigoso' => [['rules' => [$rule('ios', 'javascript:alert(1)')], 'to' => '/z'], 'full https:// address'],
        ] as $what => [$in, $text]) {
            $o = self::$site->call('redirect_save', $in + ['from' => '/erros']);
            self::assertSame('invalid_redirect', self::code($o), $what);
            self::assertStringContainsString($text, Json::encode($o->data), $what);
        }
        foreach ([['rules' => [$rule('ios', '/x', 301)]], ['rules' => [['match' => ['device' => 'geladeira'], 'to' => '/x']]], ['rules' => [['to' => '/x']]]] as $in) {
            self::assertSame('invalid_arguments', self::code(self::$site->call('redirect_save', $in + ['from' => '/erros', 'to' => '/z'])));
        }
        self::assertSame('redirect_needs_target', self::code(self::$site->call('redirect_save', ['from' => '/erros'])));

        // Laço de um aparelho só; e o que parece laço, mas não é para ninguém.
        self::$site->ok('redirect_save', ['from' => '/ida', 'to' => 'https://example.com/', 'rules' => [$rule('android', '/volta')]]);
        self::assertSame('redirect_loop', self::code(self::$site->call('redirect_save', ['from' => '/volta', 'to' => '/ida'])));
        self::$site->ok('redirect_save', ['from' => '/volta', 'to' => '/ida', 'rules' => [$rule('android', self::PLAY)]]);
        self::assertSame([302, '/ida'], self::visit('/volta'));
        self::assertSame('redirect_loop', self::code(self::$site->call('redirect_save', ['from' => '/eu', 'to' => 'https://example.com/', 'rules' => [$rule('ios', '/eu')]])));
    }

    public function testListAndDiagnosisShowTheRulesAndWhatIsBroken(): void
    {
        self::$site->ok('redirect_save', ['from' => '/lista', 'rules' => [...self::STORES, ['match' => ['device' => 'desktop'], 'to' => '/sumiu']]]);
        $r = self::$site->ok('redirect_list', ['from' => '/lista']);
        self::assertSame(1, $r['total']);
        $x = Data::maps($r, 'redirects')[0];
        self::assertSame(['/lista', '', false, true, false], [$x['from'], $x['to'], $x['permanent'], $x['preserve_query'], $x['automatic']]);
        self::assertSame(['android', 'ios', 'desktop'], array_map(static fn (array $q): string => Data::str($q, 'match.device'), Data::maps($x, 'rules')));
        $why = Json::encode($x['problems']);
        self::assertStringContainsString('no page is published at /lista', $why);
        self::assertStringContainsString('the desktop rule points to /sumiu', $why);
        $d = array_column(Data::maps(self::$site->ok('site_diagnose', []), 'content'), null, 'problem');
        self::assertStringContainsString('/sumiu', Json::encode($d['broken_redirects'] ?? null));
        self::page('/lista');
        self::page('/sumiu');
        self::assertArrayNotHasKey('problems', Data::maps(self::$site->ok('redirect_list', ['from' => '/lista']), 'redirects')[0]);
        $all = self::$site->ok('redirect_list', ['limit' => 1]);
        self::assertCount(1, Data::maps($all, 'redirects'));
        self::assertSame('missing_scope', self::code(self::$site->call('redirect_save', ['from' => '/x', 'to' => '/y'], self::$site->agent('Leitor', ['content:read']))));
    }

    public function testWhatTheSystemItselfServesIsNotBroken(): void
    {
        foreach (['/mapa' => '/sitemap.xml', '/robos' => '/robots.txt', '/novidades-rss' => '/feed.xml', '/procurar' => '/busca/', '/gerir' => '/painel'] as $from => $to) {
            self::assertArrayNotHasKey('warnings', self::$site->ok('redirect_save', ['from' => $from, 'to' => $to]), $to);
            self::assertSame([301, $to], self::visit($from));
            if ($to !== '/painel') {
                self::assertSame(200, self::visit($to)[0], $to);
            }
        }
        // O endereço da busca em inglês não existe em um site em português, e o de uma rota só de envio não abre.
        foreach (['/find' => '/search', '/sair' => '/painel/sair', '/quase' => '/sitemap.xml.gz'] as $from => $to) {
            self::assertStringContainsString("$to, which does not exist", str_replace('\\/', '/', Json::encode(self::$site->ok('redirect_save', ['from' => $from, 'to' => $to])['warnings'] ?? null)));
        }
        self::page('/com-links', ['blocks' => [['component' => 'core/text', 'props' => ['html' => '<p><a href="/busca/">Busca</a> <a href="/sitemap.xml">Mapa</a> <a href="/feed.xml">RSS</a> <a href="/link-quebrado">Nada</a> <a href="/search">Search</a></p>']]]]);
        $d = array_column(Data::maps(self::$site->ok('site_diagnose', []), 'content'), null, 'problem');
        $broken = array_column(Data::maps($d, 'broken_redirects.items'), 'from');
        self::assertSame([], array_intersect(['/mapa', '/robos', '/novidades-rss', '/procurar', '/gerir'], $broken));
        self::assertSame(['/quase', '/sair', '/find'], array_values(array_intersect($broken, ['/find', '/sair', '/quase'])));
        $links = array_column(array_filter(Data::maps($d, 'broken_links.items'), static fn (array $l): bool => $l['page'] === '/com-links'), 'link');
        self::assertSame(['/link-quebrado', '/search'], $links);
    }

    /** O Google Play lê a origem dentro de um só parâmetro, "referrer", com o próprio "=" codificado. */
    public function testParametersAreMappedToWhatTheStoreReads(): void
    {
        self::$site->ok('redirect_save', ['from' => '/instalar', 'to' => self::PLAY, 'preserve_query' => false, 'param_map' => ['referrer' => 'oppref={oppref}']]);
        self::assertSame([301, self::PLAY . '&referrer=oppref%3DXYZ'], self::visit('/instalar?oppref=XYZ&utm_source=insta'));
        self::assertSame([301, self::PLAY . '&referrer=oppref%3Da%26id%3Doutro'], self::visit('/instalar?oppref=a%26id%3Doutro'), 'nada do que chega abre outro parâmetro');
        self::assertSame([301, self::PLAY], self::visit('/instalar?utm_source=insta'), 'sem o valor, o destino fica como está');

        // Junto com as regras por aparelho e com a campanha; a regra não precisa repetir o mapa.
        self::$site->ok('redirect_save', ['from' => '/app', 'to' => 'https://exemplo.com.br/baixar', 'rules' => self::STORES, 'preserve_query' => true, 'permanent' => false, 'param_map' => ['referrer' => 'oppref={oppref}&de={utm_source}']]);
        self::assertSame([302, self::PLAY . '&referrer=oppref%3DX%26de%3Dinsta&oppref=X&utm_source=insta'], self::visit('/app?utm_source=insta&oppref=X', self::ANDROID));
        self::assertSame([302, 'https://exemplo.com.br/baixar'], self::visit('/app'));
        $r = array_column(Data::maps(self::$site->ok('redirect_list'), 'redirects'), null, 'from')['/app'];
        self::assertSame(['referrer' => 'oppref={oppref}&de={utm_source}'], Data::map($r, 'param_map'));

        foreach ([['a' => 'fixo'], ['a' => '{cookie:_fbc}'], ['a' => '{previa}'], ['a b' => '{b}']] as $bad) {
            self::assertNotSame('sem erro', self::code(self::$site->call('redirect_save', ['from' => '/ruim', 'to' => '/', 'param_map' => $bad])), Json::encode($bad));
        }
        self::assertSame(404, self::visit('/ruim')[0]);
    }

    public function testTheBlockCarriesTheMapAndTheReplace(): void
    {
        $block = static fn (array $props): array => ['blocks' => [['component' => 'core/redirect', 'props' => $props + ['to' => self::PLAY, 'button' => 'Abrir a loja']]]];
        self::page('/abrindo', $block(['param_map' => ['referrer' => 'oppref={oppref}'], 'replace' => true]));
        self::page('/abrindo-antes', $block([]));
        $b = new Browser(self::$site);
        $html = $b->get('/abrindo?oppref=XYZ')->body();
        self::assertStringContainsString('data-ir-mapa="referrer=oppref%3D%7Boppref%7D"', $html, 'o mapa vai na página, e o valor é posto no navegador: a página do cache é a mesma para todos');
        self::assertStringContainsString('data-ir-troca="1"', $html);
        self::assertStringNotContainsString('XYZ', $html);
        self::assertStringContainsString('data-ir-troca=""', $b->get('/abrindo-antes')->body());
        $cs = self::open();
        $o = self::$site->call('content_create', $block(['param_map' => ['referrer' => 'fixo']]) + ['changeset_id' => $cs, 'type' => 'page', 'title' => 'X', 'path' => '/x']);
        self::assertStringContainsString('param_map', Json::encode($o->data));
        self::assertSame('invalid_blocks', self::code($o));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }
}
