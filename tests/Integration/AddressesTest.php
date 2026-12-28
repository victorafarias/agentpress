<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Analytics\Goals;
use AgentPress\Settings\Settings;
use AgentPress\Site\Addresses;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Server;
use AgentPress\Tests\Site;

/** O endereço público de cada página termina com barra, e o caminho gravado não. */
final class AddressesTest extends IntegrationTestCase
{
    private const HTML = '<p>'
        . '<a href="/contato">1</a> <a href="/contato/?a=1">2</a> <a href="/contato?a=1&amp;b=2#mapa">3</a> <a href="/Contato">4</a>'
        . '<a href="https://casa.example/contato">5</a> <a href="https://casa.example.outro.example/contato">6</a>'
        . '<a href="/loja/produto">7</a> <a href="/tabela.html">8</a> <a href="/blog">9</a> <a href="/">10</a> <a href="#fim">11</a> <a href="/_ap/membro/entrar">12</a>'
        . '</p>';

    private static int $n = 0;

    /** @param list<array<string, mixed>> $pages */
    private static function publish(Site $site, array $pages): void
    {
        $cs = Data::str($site->ok('changeset_open', ['title' => 'Páginas']), 'changeset_id');
        foreach ($pages as $p) {
            $site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página'] + $p + ['blocks' => []]);
        }
        $site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /** @return array{int, string} */
    private static function ask(string $path): array
    {
        $b = new Browser(self::$site);
        // Cada pergunta é de outra pessoa: quem volta ao mesmo endereço em seguida recebe a página.
        $b->ip = '198.51.100.' . ++self::$n;
        $b->get($path, [], false);

        return [$b->status(), $b->header('Location')];
    }

    public function testEveryKindOfPageHasOneAddress(): void
    {
        self::publish(self::$site, [['path' => '/'], ['path' => '/a-casa'], ['path' => '/contato/'], ['path' => '/tabela.html'], ['path' => '/versao-1.0'], ['type' => 'post', 'path' => '/blog/pinhao']]);
        foreach (['/', '/a-casa/', '/contato/', '/tabela.html', '/versao-1.0/', '/blog/', '/blog/pinhao/', '/busca/?q=casa'] as $p) {
            self::assertSame([200, ''], self::ask($p), $p);
        }
        foreach (['/a-casa' => '/a-casa/', '/A-Casa/' => '/a-casa/', '/tabela.html/' => '/tabela.html', '/versao-1.0' => '/versao-1.0/', '/blog' => '/blog/', '/blog/pinhao' => '/blog/pinhao/', '/busca?q=casa' => '/busca/?q=casa'] as $from => $to) {
            self::assertSame([301, $to], self::ask($from), $from);
        }
        self::assertSame([301, '/a-casa/?utm_source=insta&b=2&a=%C3%A9'], self::ask('/a-casa?utm_source=insta&b=2&a=%C3%A9'), 'os parâmetros seguem como vieram');
        foreach (['/nada', '/nada/', '/nada?x=1'] as $p) {
            self::assertSame([404, ''], self::ask($p), 'o que não existe diz logo que não existe');
        }
    }

    public function testWhatTheToolsTake(): void
    {
        $r = self::$site->ok('content_get', ['path' => '/contato/']);
        self::assertSame('/contato', Data::str(Data::map($r, 'entry') ?: $r, 'path'), 'o caminho gravado não tem a barra');
        self::assertSame('/contato', Data::str(Data::map(self::$site->ok('content_get', ['path' => '/contato']), 'entry') ?: $r, 'path'));
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Prévia']), 'changeset_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Nova', 'path' => '/nova', 'blocks' => []]);
        $p = self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/nova']);
        self::assertStringStartsWith('https://casa.example/nova/?previa=', Data::str($p, 'url'));
        self::assertStringStartsWith('https://casa.example/nova/?previa=', Data::str(Data::maps($p, 'changed_pages')[0], 'url'));
        self::assertSame(200, (new Browser(self::$site))->get(Data::str($p, 'url'), [], false)->status());
        // Metas e serviços aceitam as duas formas e guardam o caminho.
        self::$site->ok('goal_save', ['changeset_id' => $cs, 'handle' => 'contato', 'kind' => 'visit', 'match' => '/contato/']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame('/contato', self::$site->get(Goals::class)->all()['contato']['match']);
        self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [['id' => 'visitas', 'provider' => 'plausible', 'config' => ['domain' => 'casa.example'], 'routes' => ['/contato/', '/', '/Blog/*']]]]]);
        self::assertSame(['/contato', '/', '/blog/*'], Data::toMap(self::$site->get(Settings::class)->map('integrations.tracking')[0] ?? null)['routes'] ?? null);
    }

    public function testLinksOfThePageAreWrittenInTheOfficialForm(): void
    {
        self::publish(self::$site, [['path' => '/links', 'blocks' => [['component' => 'core/text', 'props' => ['html' => self::HTML]], ['component' => 'core/cta', 'props' => ['title' => 'Venha', 'action' => ['label' => 'Ir', 'href' => '/a-casa']]]]]]);
        $h = (new Browser(self::$site))->get('/links/')->body();
        preg_match_all('#<a [^>]*?href="([^"]*)"[^>]*>(\d+|Ir)</a>#', $h, $m);
        self::assertSame([
            1 => '/contato/', 2 => '/contato/?a=1', 3 => '/contato/?a=1&amp;b=2#mapa', 4 => '/contato/', 5 => 'https://casa.example/contato/', 6 => 'https://casa.example.outro.example/contato',
            7 => '/loja/produto', 8 => '/tabela.html', 9 => '/blog/', 10 => '/', 11 => '#fim', 12 => '/_ap/membro/entrar', 'Ir' => '/a-casa/',
        ], array_combine($m[2], $m[1]), 'só muda o que é página deste site');
        self::$site->ok('settings_update', ['settings' => ['privacy.policy_path' => '/contato', 'consent.enabled' => true]]);
        self::assertSame(2, substr_count((new Browser(self::$site))->get('/links/')->body(), '<a href="/contato/">Política de privacidade</a>'), 'no rodapé e no aviso de cookies');
        $a = self::$site->get(Addresses::class);
        self::assertSame(['/contato/#x', '/loja', '//outro.example/contato', 'https://outro.example/contato'], array_map($a->link(...), ['/contato#x', '/loja', '//outro.example/contato', 'https://outro.example/contato']));
    }

    public function testRedirectsGoStraightToTheOfficialAddress(): void
    {
        self::$site->ok('redirect_save', ['from' => '/velho', 'to' => '/contato']);
        self::$site->ok('redirect_save', ['from' => '/sistema', 'to' => '/app/entrar']);
        foreach (['/velho', '/velho/', '/Velho'] as $p) {
            self::assertSame([301, '/contato/'], self::ask($p), 'um salto só');
        }
        self::assertSame([301, '/app/entrar'], self::ask('/sistema/'), 'um endereço que não é página daqui fica como foi escrito');
    }

    /** O navegador que guardou o redirecionamento antigo, do endereço com barra para o sem barra, iria e voltaria sem parar. */
    public function testBrowserWithTheOldRedirectStillOpensThePage(): void
    {
        $b = new Browser(self::$site);
        self::assertSame(301, $b->get('/a-casa', [], false)->status());
        self::assertStringContainsString('no-store', $b->header('Cache-Control'), 'este ninguém guarda');
        self::assertSame(200, $b->get('/a-casa?utm_source=x', [], false)->status(), 'de volta, a página abre onde a pessoa está');
        self::assertStringContainsString('no-store', $b->header('Cache-Control'));
        self::assertStringContainsString('<link rel="canonical" href="https://casa.example/a-casa/">', $b->body());
        self::assertSame(301, $b->get('/contato', [], false)->status(), 'cada página tem a própria marca');
        self::assertSame([], $b->cookies, 'sem cookie: a pessoa ainda não respondeu ao aviso');
        self::assertSame(301, self::ask('/a-casa')[0], 'a marca é de quem voltou, não de todos');
        $b->agent = 'curl/8.5.0';
        self::assertSame([301, 301], [$b->get('/a-casa', [], false)->status(), $b->get('/a-casa', [], false)->status()], 'um programa sem nada guardado vê sempre o mesmo');
    }

    public function testOnlyTheOfficialAddressComesReadyFromTheFile(): void
    {
        $s = Server::start();
        try {
            self::publish($s->site, [['path' => '/a-casa']]);
            self::assertSame(200, $s->get('/a-casa/')['status']);
            self::assertStringContainsString('X-AgentPress-Cache: sim', $s->get('/a-casa/?utm_source=x')['headers']);
            self::assertSame(301, $s->get('/a-casa')['status'], 'o outro nunca sai do arquivo');
        } finally {
            $s->stop();
        }
    }

    public function testSiteInAFolder(): void
    {
        $site = Site::create(url: 'https://casa.example/pousada');
        try {
            self::publish($site, [['path' => '/contato'], ['path' => '/links', 'seo' => ['canonical' => '/contato'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p><a href="/contato">1</a> <a href="https://casa.example/contato">2</a> <a href="https://casa.example/pousada/contato">3</a></p>']]]]]);
            $b = new Browser($site);
            $b->base = 'https://casa.example/pousada';
            self::assertSame([301, '/pousada/contato/?a=1'], [$b->get('/contato?a=1', [], false)->status(), $b->header('Location')]);
            $b->get('/links/', [], false);
            self::assertSame(200, $b->status());
            foreach (['href="/pousada/contato/">1<', 'href="https://casa.example/contato">2<', 'href="https://casa.example/pousada/contato/">3<', '<link rel="canonical" href="https://casa.example/pousada/contato/">'] as $x) {
                self::assertStringContainsString($x, $b->body());
            }
        } finally {
            $site->destroy();
        }
    }

    public function testAddressOfAPath(): void
    {
        foreach (['/' => '/', '/a' => '/a/', '/a/' => '/a/', '/a/b?c=/d#e' => '/a/b/?c=/d#e', '/a#b' => '/a/#b', '/?q=1' => '/?q=1', '/a.pdf' => '/a.pdf', '/v1.0' => '/v1.0/', '/a.pdf?x' => '/a.pdf?x'] as $path => $address) {
            self::assertSame($address, Text::address($path), $path);
        }
    }
}
