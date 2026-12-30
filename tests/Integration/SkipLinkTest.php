<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\Components;
use AgentPress\Theme\SkipLink;
use PHPUnit\Framework\Attributes\DataProvider;

/** O link que pula para o conteúdo: sempre um, e sempre um que funcione. */
final class SkipLinkTest extends IntegrationTestCase
{
    private const OPENING = '<a class="pular" href="#{{ block.id }}-inicio">{{ props.skip }}</a><nav><a href="/">Início</a></nav><div id="{{ block.id }}-inicio" tabindex="-1"><h1>Assine</h1></div>';
    private const SCHEMA = ['type' => 'object', 'properties' => ['skip' => ['type' => 'string', 'title' => 'Texto do link', 'default' => 'Ir para o conteúdo']]];

    /** @param array<string, mixed> $more */
    private static function component(string $cs, string $name, string $template, array $more = []): void
    {
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/' . $name, 'label' => ucfirst($name), 'description' => 'Teste.', 'schema' => self::SCHEMA, 'template' => $template, 'example' => (object) []] + $more);
    }

    /**
     * @param list<string> $components
     * @param array<string, mixed> $more
     */
    private static function page(string $cs, string $path, array $components, array $more = ['canvas_mode' => true]): void
    {
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página ' . $path, 'path' => $path, 'blocks' => array_map(static fn (string $c): array => ['component' => $c, 'props' => $c === 'core/text' ? ['html' => '<p>Leia <a href="/">mais</a>.</p>'] : (object) []], $components)] + $more);
    }

    /** @return list<string> para onde cada link da página que pula ao conteúdo leva */
    private static function links(string $html): array
    {
        preg_match_all('#<a [^>]*href="\#([^"]+)"[^>]*>Ir para o conteúdo</a>#u', $html, $m);

        return $m[1];
    }

    /** @return list<mixed> */
    private static function diagnosed(): array
    {
        foreach (Data::maps(self::$site->ok('site_diagnose'), 'content') as $c) {
            if ($c['problem'] === 'two_links_to_skip_to_the_content') {
                return array_values(Data::maps($c, 'items'));
            }
        }

        return [];
    }

    /** O teste de aceite pedido, e os casos em que o link do sistema precisa ficar. */
    public function testAPageHasOneLinkAndItLeadsToTheContent(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Vendas', 'reason' => 'Teste.']), 'changeset_id');
        self::component($cs, 'abertura', self::OPENING, ['capabilities' => ['skip-link']]);
        self::component($cs, 'antiga', self::OPENING);
        self::page($cs, '/declara', ['site/abertura', 'core/text']);
        self::page($cs, '/nao-declara', ['site/antiga', 'core/text']);
        self::page($cs, '/declara-depois', ['core/text', 'site/abertura']);
        self::page($cs, '/declara-com-cabecalho', ['site/abertura'], []);
        self::page($cs, '/declara-sem-cabecalho', ['site/abertura'], ['hide_header' => true]);
        self::page($cs, '/comum', ['core/text']);
        $preview = static fn (string $path): string => html_entity_decode((new Browser(self::$site))->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => $path]), 'url'))->body());
        self::assertStringNotContainsString('two links to skip', $preview('/declara'));
        self::assertStringContainsString('site/abertura: this page has two links to skip', $preview('/declara-depois'));
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        $html = (new Browser(self::$site))->get('/declara/')->body();
        $links = self::links($html);
        self::assertCount(1, $links, 'um só');
        self::assertNotSame('conteudo', $links[0], 'e é o do componente');
        self::assertStringContainsString('Assine', explode('</div>', explode('id="' . $links[0] . '"', $html)[1])[0], 'que leva ao conteúdo');
        self::assertCount(1, self::links((new Browser(self::$site))->get('/declara-sem-cabecalho/')->body()));

        // Sem a declaração, ou sem servir no lugar do link do sistema, nada muda: os dois ficam.
        foreach (['/nao-declara/', '/declara-depois/', '/declara-com-cabecalho/'] as $path) {
            self::assertSame('conteudo', self::links((new Browser(self::$site))->get($path)->body())[0], $path);
            self::assertCount(2, self::links((new Browser(self::$site))->get($path)->body()), $path);
        }
        self::assertSame(['conteudo'], self::links((new Browser(self::$site))->get('/comum/')->body()));

        self::assertSame([
            ['page' => '/nao-declara', 'components' => ['site/antiga']],
            ['page' => '/declara-depois', 'components' => ['site/abertura']],
            ['page' => '/declara-com-cabecalho', 'components' => ['site/abertura']],
        ], self::diagnosed());
        self::assertSame(['skip-link'], self::$site->ok('component_get', ['component' => 'site/abertura'])['capabilities']);
    }

    /** A declaração vale enquanto ninguém a tira, e tirar é mandar a lista vazia. */
    public function testTheDeclarationStaysUntilItIsTaken(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Vendas', 'reason' => 'Teste.']), 'changeset_id');
        self::component($cs, 'topo', self::OPENING, ['capabilities' => ['skip-link']]);
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/topo', 'label' => 'Topo da página']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(['skip-link'], self::$site->ok('component_get', ['component' => 'site/topo'])['capabilities']);
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Vendas', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/topo', 'capabilities' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertArrayNotHasKey('capabilities', self::$site->ok('component_get', ['component' => 'site/topo']));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function templates(): iterable
    {
        yield 'o link e depois o destino' => [self::OPENING, true];
        yield 'texto antes do link' => ['<p>Oi</p><a href="#a">Pular</a><div id="a">x</div>', true];
        yield 'aspas simples' => ["<a class='x' href='#a'>Pular</a><div class='b' id='a'>x</div>", true];
        yield 'condição com sinal de maior' => ['{% if props.n > 1 %}<p class="{{ props.n > 2 ? "a" }}">x</p>{% endif %}<a href="#a">Pular</a><div id="a">x</div>', true];
        yield 'link comentado' => ['{# <a href="/x"> #}<!-- <button> --><a href="#a">Pular</a><div id="a">x</div>', true];
        yield 'sem link' => ['<h1>Assine</h1>', false];
        yield 'outro link antes' => ['<a href="/">Início</a><a href="#a">Pular</a><div id="a">x</div>', false];
        yield 'botão antes' => ['<button type="button">Menu</button><a href="#a">Pular</a><div id="a">x</div>', false];
        yield 'área com tabindex antes' => ['<div role="region" tabindex="0">x</div><a href="#a">Pular</a><div id="a">x</div>', false];
        yield 'destino que não existe' => ['<a href="#a">Pular</a><div id="b">x</div>', false];
        yield 'destino em volta do link' => ['<div id="a"><a href="#a">Pular</a><p>x</p></div>', false];
        yield 'destino do sistema, que fica em volta' => ['<a href="#conteudo">Pular</a><div>x</div>', false];
        yield 'destino de nome parecido' => ['<a href="#a">Pular</a><div data-id="a">x</div>', false];
        yield 'link para outra página' => ['<a href="/x#a">Pular</a><div id="a">x</div>', false];
    }

    #[DataProvider('templates')]
    public function testOnlyALinkThatWorksCanBeDeclared(string $template, bool $works): void
    {
        self::assertSame($works, SkipLink::leads($template));
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Vendas', 'reason' => 'Teste.']), 'changeset_id');
        $r = self::$site->call('component_save', ['changeset_id' => $cs, 'handle' => 'site/teste', 'label' => 'Teste', 'description' => 'Teste.', 'schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'title' => 'N'], 'skip' => ['type' => 'string', 'title' => 'S']]], 'template' => $template, 'capabilities' => ['skip-link']]);
        self::assertSame(!$works, $r->error, Json::encode($r->data));
        if (!$works) {
            self::assertStringContainsString('needs the first link or button', Json::encode($r->data));
        }
    }

    /** Os blocos do sistema não trazem um link desses: um falso aviso apareceria em todos os sites. */
    public function testNoComponentOfTheSystemBringsOne(): void
    {
        foreach (self::$site->get(Components::class)->all() as $h => $c) {
            if ($c['source'] === 'core') {
                self::assertDoesNotMatchRegularExpression('/href="#(?!conteudo" data-fechar)[^"{]*"/', Data::str($c, 'template'), $h);
            }
        }
    }
}
