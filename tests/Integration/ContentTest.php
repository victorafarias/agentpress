<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Tipos, campos, blocos, termos, menus, endereços e redirecionamentos. */
final class ContentTest extends IntegrationTestCase
{
    private static int $n = 0;

    private function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Teste ' . ++self::$n]), 'changeset_id');
    }

    private function publish(string $cs): void
    {
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private function fail2(string $tool, array $args, string $code): array
    {
        $o = self::$site->call($tool, $args);
        self::assertTrue($o->error, $tool . ' deveria falhar');
        self::assertSame($code, Data::str($o->data, 'error.code'), json_encode($o->data, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertNotSame('', Data::str($o->data, 'error.next'), "$code sem próximo passo");

        return Data::map($o->data, 'error.details');
    }

    public function testChangingATypeWithContentShowsTheImpactFirst(): void
    {
        $cs = $this->open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'evento', 'label' => 'Evento', 'label_plural' => 'Eventos', 'fields' => [['name' => 'data', 'type' => 'date', 'required' => true, 'filterable' => true], ['name' => 'local', 'type' => 'text']]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'evento', 'title' => 'Festa junina', 'fields' => ['data' => '2026-06-24', 'local' => 'Quintal']]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'evento', 'title' => 'Sarau', 'fields' => ['data' => '2026-08-01']]);
        $this->publish($cs);
        $cs = $this->open();
        $new = ['changeset_id' => $cs, 'handle' => 'evento', 'fields' => [['name' => 'data', 'type' => 'date', 'required' => true, 'filterable' => true], ['name' => 'lotacao', 'type' => 'number', 'required' => true]]];
        $d = $this->fail2('content_type_save', $new, 'type_impact');
        self::assertSame(2, Data::int($d, 'impact.entries'));
        self::assertSame(1, Data::int($d, 'impact.entries_losing_data.local'));
        self::assertSame(2, Data::int($d, 'impact.entries_with_problems'));
        self::assertSame(0, self::db()->int('SELECT COUNT(*) FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE c.public_id = ?', [$cs]), 'nada gravado');
        self::assertSame('evento', self::$site->ok('content_type_save', $new + ['accept_impact' => true])['type']);
        $this->publish($cs);
        self::assertSame(200, (new Browser(self::$site))->get('/eventos/sarau')->status());
    }

    public function testFieldsAreValidatedOneByOne(): void
    {
        $cs = $this->open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'produto', 'label' => 'Produto', 'fields' => [
            ['name' => 'preco', 'type' => 'number', 'min' => 0, 'required' => true], ['name' => 'cor', 'type' => 'select', 'options' => ['azul', 'verde']], ['name' => 'site', 'type' => 'url'], ['name' => 'dia', 'type' => 'date'], ['name' => 'foto', 'type' => 'image'],
        ]]);
        $d = $this->fail2('content_create', ['changeset_id' => $cs, 'type' => 'produto', 'title' => 'Xícara', 'fields' => ['preco' => -1, 'cor' => 'roxo', 'site' => 'javascript:alert(1)', 'dia' => '2026-02-31', 'foto' => 'nao-existe', 'inventado' => 1]], 'invalid_content');
        $fields = array_column(Data::maps($d, 'problems'), 'field');
        foreach (['preco', 'cor', 'site', 'dia', 'foto', 'inventado'] as $f) {
            self::assertContains('fields.' . $f, $fields, implode(', ', array_map(Data::toStr(...), $fields)));
        }
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {entries} WHERE type_handle = 'produto'"));
    }

    public function testInvalidBlockOperationIsRefusedWholeWithBlockAndField(): void
    {
        $cs = $this->open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Blocos', 'blocks' => [
            ['id' => 'topo', 'component' => 'core/hero', 'props' => ['title' => 'Olá']], ['id' => 'grupo', 'component' => 'core/group', 'children' => [['id' => 'dentro', 'component' => 'core/text', 'props' => ['html' => '<p>Um</p>']]]],
        ]]), 'entry_id');
        $d = $this->fail2('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => [['op' => 'set', 'block' => 'topo', 'path' => 'props.title', 'value' => 'Mudou'], ['op' => 'set', 'block' => 'topo', 'path' => 'props.layout', 'value' => 'giratório']]], 'invalid_blocks');
        self::assertSame('topo', Data::str($d, 'problems.0.block'));
        self::assertSame('props.layout', Data::str($d, 'problems.0.field'));
        $this->fail2('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => [['op' => 'remove', 'block' => 'dentro'], ['op' => 'remove', 'block' => 'sumido']]], 'invalid_operation');
        $e = self::$site->ok('content_get', ['entry_id' => $id, 'changeset_id' => $cs]);
        self::assertSame('Olá', Data::str($e, 'blocks.0.props.title'), 'a primeira operação também não vale');
        self::assertSame('dentro', Data::str($e, 'blocks.1.children.0.id'));
        $r = self::$site->ok('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => [
            ['op' => 'insert', 'block' => ['id' => 'novo', 'component' => 'core/text', 'props' => ['html' => '<p>Dois</p>']], 'after' => 'dentro'], ['op' => 'move', 'block' => 'grupo', 'before' => 'topo'], ['op' => 'set', 'block' => 'topo', 'path' => 'props.title', 'value' => 'Oi'],
        ]]);
        self::assertSame(['grupo', 'topo'], array_column(Data::maps($r, 'blocks'), 'id'));
        $e = self::$site->ok('content_get', ['entry_id' => $id, 'changeset_id' => $cs]);
        self::assertSame(['dentro', 'novo'], array_column(Data::maps($e, 'blocks.0.children'), 'id'));
    }

    public function testMovingAPageCreatesRedirectsWithoutChainsOrLoops(): void
    {
        $cs = $this->open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Um', 'path' => '/um']), 'entry_id');
        $this->publish($cs);
        foreach (['/dois', '/tres', '/quatro'] as $p) {
            $cs = $this->open();
            self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'path' => $p]);
            $this->publish($cs);
        }
        $b = new Browser(self::$site);
        foreach (['/um', '/dois', '/tres'] as $p) {
            $b->get($p, [], false);
            self::assertSame(301, $b->status());
            self::assertSame('/quatro/', $b->header('Location'), "$p vai direto ao destino");
        }
        $cs = $this->open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'path' => '/um']);
        $this->publish($cs);
        self::assertSame(200, $b->get('/um/', [], false)->status(), 'voltar ao primeiro endereço não cria laço');
        self::assertSame('/um/', $b->get('/quatro', [], false)->header('Location'));
        self::assertSame(0, self::db()->int('SELECT COUNT(*) FROM {redirects} a JOIN {redirects} b ON b.source_path = a.target'), 'nenhuma corrente');
        self::$site->ok('redirect_save', ['from' => '/a1', 'to' => '/a2']);
        self::$site->ok('redirect_save', ['from' => '/a2', 'to' => '/a3']);
        self::assertSame('/a3', $b->get('/a1', [], false)->header('Location'));
        $this->fail2('redirect_save', ['from' => '/a3', 'to' => '/a1'], 'redirect_loop');
        $this->fail2('redirect_save', ['from' => '/um', 'to' => '/a1'], 'redirect_over_page');
    }

    public function testTermsAndMenus(): void
    {
        $t = self::$site->ok('term_save', ['taxonomy' => 'category', 'name' => 'Receitas da serra']);
        self::assertSame('receitas-da-serra', $t['slug']);
        $cs = $this->open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'post', 'title' => 'Pão de queijo', 'terms' => ['category' => ['receitas-da-serra']]]), 'entry_id');
        $this->fail2('content_create', ['changeset_id' => $cs, 'type' => 'post', 'title' => 'Outro', 'terms' => ['category' => ['nao-existe']]], 'term_not_found');
        self::$site->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'items' => [['entry_id' => $id], ['label' => 'Fora', 'href' => 'https://example.com']]]);
        $this->fail2('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'items' => [['label' => 'Ruim', 'href' => 'javascript:alert(1)']]], 'invalid_menu');
        $this->publish($cs);
        $b = new Browser(self::$site);
        self::assertStringContainsString('Pão de queijo', $b->get('/blog/category/receitas-da-serra')->text());
        self::assertStringContainsString('href="/blog/pao-de-queijo/"', $b->get('/blog')->body());
        $r = self::$site->ok('content_search', ['type' => 'post', 'terms' => ['category' => ['receitas-da-serra']]]);
        self::assertSame(1, $r['total']);
    }

    public function testRepeatingWithTheSameKeyDoesNotDuplicate(): void
    {
        $cs = $this->open();
        $args = ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Repetida', 'idempotency_key' => 'chave-1'];
        $first = self::$site->ok('content_create', $args);
        self::assertEquals($first + ['replayed' => true], self::$site->ok('content_create', $args));
        $this->fail2('content_create', ['title' => 'Diferente'] + $args, 'idempotency_mismatch');
        self::$site->agent();
        $r = self::parallel(5, static fn (int $i, $site): array => $site->call('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Paralela', 'idempotency_key' => 'chave-2'])->data);
        self::assertSame(1, self::db()->int("SELECT COUNT(*) FROM {entries} WHERE title = 'Paralela'"), json_encode($r) ?: '');
    }

    public function testRestrictedHtmlLosesScripts(): void
    {
        $cs = $this->open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Limpeza', 'blocks' => [
            ['component' => 'core/text', 'props' => ['html' => '<p onclick="x()">Oi <script>alert(1)</script><a href="javascript:alert(1)">link</a><img src=x onerror=alert(1)></p>']],
            ['component' => 'core/html', 'props' => ['html' => '<div class="ok" style="position:fixed"><iframe src="https://mal.example"></iframe><form action="https://mal.example"><input name="senha"></form><svg><script>1</script></svg>texto</div>']],
        ]]), 'entry_id');
        $e = json_encode(self::$site->ok('content_get', ['entry_id' => $id, 'changeset_id' => $cs]), JSON_UNESCAPED_SLASHES) ?: '';
        foreach (['<script', 'onclick', 'onerror', 'javascript:', '<iframe', '<form', '<input', 'style='] as $bad) {
            self::assertStringNotContainsString($bad, $e, $bad);
        }
        self::assertStringContainsString('texto', $e);
    }
}
