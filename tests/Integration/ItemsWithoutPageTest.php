<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Um item pode existir só para outras páginas, e um campo pode existir só para quem administra. */
final class ItemsWithoutPageTest extends IntegrationTestCase
{
    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Tipos', 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function publish(string $cs): void
    {
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /** @param array<string, mixed> $in */
    private static function item(string $cs, array $in): string
    {
        return Data::str(self::$site->ok('content_create', ['changeset_id' => $cs] + $in), 'entry_id');
    }

    /** @param array<string, mixed> $in */
    private static function type(array $in): void
    {
        $cs = self::open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs] + $in);
        self::publish($cs);
    }

    private static function get(string $path): Browser
    {
        return (new Browser(self::$site))->get($path, [], false);
    }

    public function testItemsWithoutAPageLeaveTheSiteAndStayInTemplates(): void
    {
        $fields = [['name' => 'preco', 'type' => 'number', 'label' => 'Preço', 'unit' => 'R$', 'filterable' => true]];
        self::type(['handle' => 'plano', 'label' => 'Plano', 'label_plural' => 'Planos', 'taxonomies' => ['faixa'], 'fields' => $fields]);
        self::$site->ok('term_save', ['taxonomy' => 'faixa', 'name' => 'Popular']);
        $cs = self::open();
        $id = self::item($cs, ['type' => 'plano', 'title' => 'Plano Araucária', 'fields' => ['preco' => 49], 'terms' => ['faixa' => ['popular']], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Jaboticaba madura.</p>']]]]);
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/tabela', 'label' => 'Tabela', 'template' => "<ul>{% for i in entries({type: 'plano'}) %}<li>[{{ i.title }}|{{ i.fields.preco }}|{{ i.url }}|{{ entry(i.id).title }}]</li>{% endfor %}</ul>", 'schema' => ['type' => 'object', 'properties' => new \stdClass()], 'example' => []]);
        self::item($cs, ['type' => 'page', 'title' => 'Preços', 'path' => '/precos', 'blocks' => [['component' => 'site/tabela', 'props' => []], ['component' => 'core/listing', 'props' => ['type' => 'plano', 'layout' => 'grid']], ['component' => 'core/text', 'props' => ['html' => '<p><a href="/planos/plano-araucaria">ver</a></p>']]]]);
        self::$site->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'items' => [['entry_id' => $id]]]);
        self::publish($cs);

        // Sem a opção, tudo como sempre foi.
        self::assertSame(200, self::get('/planos/plano-araucaria/')->status());
        self::assertSame(200, self::get('/planos/')->status());
        self::assertSame(200, self::get('/planos/faixa/popular/')->status());
        self::assertStringContainsString('/planos/plano-araucaria/</loc>', self::get('/sitemap.xml')->body());
        self::assertStringContainsString('Plano Araucária</a>', self::get('/busca/?q=jaboticaba')->body());
        $list = Data::maps(self::$site->ok('content_type_list', ['type' => 'plano']), 'types')[0];
        self::assertArrayNotHasKey('public_page', $list, 'um tipo antigo continua com a mesma definição');

        $cs = self::open();
        $r = self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'plano', 'public_page' => false]);
        self::assertSame(1, Data::int($r, 'impact.entries_losing_their_page'));
        self::assertSame(200, self::get('/planos/plano-araucaria/')->status(), 'antes de publicar, nada muda');
        self::publish($cs);

        self::assertSame(404, self::get('/planos/plano-araucaria/')->status());
        self::assertSame(404, self::get('/planos/plano-araucaria')->status());
        self::assertSame(404, self::get('/planos/')->status());
        self::assertSame(404, self::get('/planos/faixa/popular/')->status());
        $map = self::get('/sitemap.xml')->body();
        self::assertStringNotContainsString('/planos', $map);
        self::assertStringContainsString('/precos/</loc>', $map);
        self::assertStringNotContainsString('Araucária', self::get('/busca/?q=jaboticaba')->body());
        $page = self::get('/precos/')->body();
        self::assertStringContainsString('[Plano Araucária|49||Plano Araucária]', $page);
        self::assertMatchesRegularExpression('#<h3[^>]*>Plano Araucária</h3>#', $page, 'a listagem mostra o item sem link');
        self::assertStringNotContainsString('href=""', $page);
        self::assertStringNotContainsString('<nav class="site-menu"', $page, 'o menu não leva a um endereço que não responde');
        // O agente e o painel continuam a achar o item.
        self::assertSame(1, Data::int(self::$site->ok('content_search', ['query' => 'jaboticaba']), 'total'));
        $panel = (new Browser(self::$site))->login()->get('/painel/conteudo/' . $id);
        self::assertStringContainsString('Sem página própria', $panel->text());
        self::assertStringContainsString('Sem página própria', $panel->get('/painel/conteudo')->text());
        // O diagnóstico aponta o link que ficou sem página, e não cobra descrição de quem não aparece em buscador.
        $found = array_column(Data::maps(self::$site->ok('site_diagnose', []), 'content'), 'items', 'problem');
        self::assertContains(['page' => '/precos', 'link' => '/planos/plano-araucaria'], $found['broken_links']);
        self::assertNotContains('/planos/plano-araucaria', $found['no_description']);

        // Com um destino, os itens levam a ele. O endereço da lista ficou livre para uma página.
        $cs = self::open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'plano', 'redirect_to' => '/Precos/#tabela']);
        self::item($cs, ['type' => 'page', 'title' => 'Conheça os planos', 'path' => '/planos']);
        self::item($cs, ['type' => 'plano', 'title' => 'Plano Jatobá', 'fields' => ['preco' => 99]]);
        self::assertSame(['/planos'], array_column(Data::maps(self::$site->ok('changeset_preview', ['changeset_id' => $cs]), 'changed_pages'), 'path'), 'só o que tem página para abrir');
        self::assertSame(['https://casa.example/planos/'], self::$site->ok('changeset_publish', ['changeset_id' => $cs])['pages']);
        $r = self::get('/planos/plano-araucaria/');
        self::assertSame([301, '/precos/#tabela'], [$r->status(), $r->header('Location')]);
        self::assertStringContainsString('no-store', $r->header('Cache-Control'));
        self::assertStringContainsString('Conheça os planos', self::get('/planos/')->body());
        self::assertStringContainsString('[Plano Araucária|49|/precos#tabela|Plano Araucária]', self::get('/precos/')->body());
        // Um redirecionamento feito para o endereço vale no lugar do destino do tipo.
        self::$site->ok('redirect_save', ['from' => '/planos/plano-araucaria', 'to' => '/planos']);
        self::assertSame('/planos/', self::get('/planos/plano-araucaria/')->header('Location'));
        self::$site->ok('redirect_save', ['from' => '/planos/plano-araucaria', 'to' => '']);

        // De volta: a página e o destino deixam de valer juntos.
        $cs = self::open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'plano', 'public_page' => true, 'archive_path' => '/todos-os-planos']);
        self::publish($cs);
        self::assertSame(200, self::get('/planos/plano-araucaria/')->status());
        self::assertSame(200, self::get('/todos-os-planos/')->status());
        self::assertArrayNotHasKey('redirect_to', Data::maps(self::$site->ok('content_type_list', ['type' => 'plano']), 'types')[0]);
    }

    public function testInternalFieldsStayOutOfThePageAndInThePanel(): void
    {
        self::type(['handle' => 'quarto', 'label' => 'Quarto', 'label_plural' => 'Quartos', 'fields' => [
            ['name' => 'resumo', 'type' => 'text', 'label' => 'Resumo', 'show_on_page' => false],
            ['name' => 'diaria', 'type' => 'number', 'label' => 'Diária', 'unit' => 'R$', 'decimals' => 2, 'required' => true, 'filterable' => true],
            ['name' => 'custo', 'type' => 'number', 'label' => 'Custo da limpeza', 'show_on_page' => false, 'min' => 0],
            ['name' => 'nota', 'type' => 'long_text', 'label' => 'Nota da equipe', 'show_on_page' => false],
            ['name' => 'reforma', 'type' => 'datetime', 'label' => 'Reforma', 'show_on_page' => false],
            ['name' => 'vizinho', 'type' => 'relation', 'to' => 'quarto', 'label' => 'Quarto vizinho', 'show_on_page' => false],
            ['name' => 'camas', 'type' => 'select', 'label' => 'Camas', 'options' => ['solteiro', 'casal'], 'multiple' => true],
        ]]);
        $cs = self::open();
        $other = self::item($cs, ['type' => 'quarto', 'title' => 'Quarto Ipê', 'fields' => ['diaria' => 300]]);
        $id = self::item($cs, ['type' => 'quarto', 'title' => 'Quarto Cedro', 'fields' => ['resumo' => 'Segredo do resumo', 'diaria' => 420, 'custo' => 73, 'nota' => 'A torneira pinga.', 'reforma' => '2026-03-10T09:30', 'vizinho' => $other, 'camas' => ['casal']]]);
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'custom-custo', 'template' => '<article class="miolo">Custa {{ entry.fields.custo }}{{ content() }}</article>']);
        self::item($cs, ['type' => 'quarto', 'title' => 'Quarto Jatobá', 'template' => 'custom-custo', 'fields' => ['diaria' => 1, 'custo' => 88]]);
        self::publish($cs);

        $page = self::get('/quartos/quarto-cedro/')->body();
        self::assertStringContainsString('<dt>Diária</dt><dd>R$ 420,00</dd>', $page);
        foreach (['Segredo do resumo', 'Custo da limpeza', '73', 'torneira', 'Nota da equipe', 'Reforma', 'Quarto Ipê'] as $hidden) {
            self::assertStringNotContainsString($hidden, (string) preg_replace('#/media/[^"]+|/assets/[^"]+#', '', $page), $hidden);
        }
        self::assertStringContainsString('Custa 88', self::get('/quartos/quarto-jatoba/')->body(), 'um modelo o lê pelo nome');
        self::assertStringNotContainsString('torneira', self::get('/quartos/')->body());
        self::assertStringNotContainsString('Quarto Cedro', self::get('/busca/?q=torneira')->body());
        self::assertSame('A torneira pinga.', Data::str(self::$site->ok('content_get', ['entry_id' => $id]), 'fields.nota'));

        // No painel, todos os campos estão no formulário, e salvar sem mexer não muda nada.
        $at = "/painel/conteudo/$id/ajustar";
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString('Custo da limpeza', $b->text());
        self::assertStringContainsString('Campo interno: o site não o mostra sozinho.', $b->text());
        $in = $b->form($at);
        $shown = Data::map($in, 'props');
        self::assertSame(['Segredo do resumo', '420', '73', 'A torneira pinga.', '2026-03-10T09:30', $other], array_map(static fn (string $k): string => Data::str($shown, $k), ['resumo', 'diaria', 'custo', 'nota', 'reforma', 'vizinho']));
        self::assertStringContainsString('<option value="' . $other . '" selected>Quarto Ipê</option>', $b->body());
        $before = Data::map(self::$site->ok('content_get', ['entry_id' => $id]), 'fields');
        self::assertSame(303, $b->post($at, $in, [], false)->status(), $b->text());
        self::assertSame(Json::encode($before), Json::encode(Data::map(self::$site->ok('content_get', ['entry_id' => $id]), 'fields')));

        $in = $b->get($at)->form($at);
        self::assertSame(303, $b->post($at, ['props' => ['custo' => '81,5', 'nota' => '', 'reforma' => '2026-04-01T14:00', 'camas' => ['casal', 'solteiro']] + Data::map($in, 'props')] + $in, [], false)->status(), $b->text());
        $now = Data::map(self::$site->ok('content_get', ['entry_id' => $id]), 'fields');
        self::assertSame([81.5, false, '2026-04-01T17:00:00Z', ['casal', 'solteiro'], 420, $other], [$now['custo'], isset($now['nota']), $now['reforma'], $now['camas'], $now['diaria'], $now['vizinho']]);

        // O erro diz qual campo, e o que a pessoa escreveu continua na tela.
        $in = $b->get($at)->form($at);
        self::assertSame(422, $b->post($at, ['props' => ['custo' => '-3', 'resumo' => 'Outro resumo'] + Data::map($in, 'props')] + $in, [], false)->status());
        self::assertStringContainsString('Custo da limpeza: o menor valor aceito é 0.', $b->text());
        self::assertStringContainsString('value="Outro resumo"', $b->body());
    }

    public function testAChangeInTheTypeAloneTakesTheTextOutOfTheSearch(): void
    {
        $fields = [['name' => 'nota', 'type' => 'long_text', 'label' => 'Nota']];
        self::type(['handle' => 'trilha', 'label' => 'Trilha', 'label_plural' => 'Trilhas', 'fields' => $fields]);
        $cs = self::open();
        self::item($cs, ['type' => 'trilha', 'title' => 'Trilha do Pico', 'fields' => ['nota' => 'Pitangueira na chegada.']]);
        self::publish($cs);
        self::assertStringContainsString('Trilha do Pico</a>', self::get('/busca/?q=pitangueira')->body());
        self::type(['handle' => 'trilha', 'fields' => [$fields[0] + ['show_on_page' => false]]]);
        self::assertStringNotContainsString('Trilha do Pico</a>', self::get('/busca/?q=pitangueira')->body());
    }

    public function testWrongOptionsAreExplained(): void
    {
        $cs = self::open();
        foreach ([
            [['handle' => 'page', 'public_page' => false], 'public_page'],
            [['handle' => 'aviso', 'public_page' => false, 'archive' => true], 'archive'],
            [['handle' => 'aviso', 'public_page' => false, 'redirect_to' => 'javascript:alert(1)'], 'redirect_to'],
            [['handle' => 'aviso', 'public_page' => false, 'redirect_to' => '//outro.example'], 'redirect_to'],
            [['handle' => 'aviso', 'redirect_to' => '/x'], 'redirect_to'],
        ] as [$in, $field]) {
            $r = self::$site->call('content_type_save', ['changeset_id' => $cs] + $in);
            self::assertStringContainsString('"field":"' . $field . '"', Json::encode($r), $field);
        }
    }
}
