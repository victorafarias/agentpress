<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Mcp\Outcome;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Layouts compostos, estilo por bloco e por página, título exato e redirecionamento, do pedido à página no ar. */
final class PageStyleTest extends IntegrationTestCase
{
    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Aparência', 'reason' => 'Teste.']), 'changeset_id');
    }

    /**
     * @param array<string, mixed> $page
     */
    private static function publish(array $page): string
    {
        $cs = self::open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page'] + $page + ['title' => 'Teste']), 'entry_id');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $id;
    }

    /** @param list<array<string, mixed>> $blocks */
    private static function refused(array $blocks): Outcome
    {
        $o = self::$site->call('content_create', ['changeset_id' => self::open(), 'type' => 'page', 'title' => 'Teste', 'path' => '/recusada', 'blocks' => $blocks]);
        self::assertSame('invalid_blocks', Data::str($o->data, 'error.code'), (string) json_encode($o->data));

        return $o;
    }

    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    /** @return array<string, mixed> */
    private static function text(string $t, string $id = ''): array
    {
        return ($id === '' ? [] : ['id' => $id]) + ['component' => 'core/text', 'props' => ['html' => "<p>$t</p>"]];
    }

    public function testApplicationSidebarWithNavigation(): void
    {
        $cs = self::open();
        self::$site->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'conta', 'label' => 'Conta', 'items' => [['label' => 'Reservas', 'href' => '/painel-hospede'], ['label' => 'Dados', 'href' => '/dados']]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::publish(['path' => '/painel-hospede', 'hide_header' => true, 'hide_footer' => true, 'blocks' => [
            ['id' => 'app', 'component' => 'core/layout', 'props' => ['arrangement' => 'sidebar-left', 'sidebar' => 'app', 'sidebar_width' => 'small'], 'children' => [
                ['component' => 'core/nav', 'props' => ['label' => 'Seções da conta', 'items' => [['label' => 'Reservas', 'href' => '/painel-hospede', 'icon' => 'calendar'], ['label' => 'Sair', 'href' => '/sair']]]],
                ['component' => 'core/group', 'props' => ['title' => 'Suas reservas'], 'children' => [self::text('Nenhuma por enquanto.')]],
            ]],
            ['component' => 'core/nav', 'props' => ['label' => 'Do menu', 'menu' => 'conta', 'direction' => 'horizontal', 'phone' => 'row']],
        ]]);
        $h = (new Browser(self::$site))->get('/painel-hospede')->body();
        self::assertMatchesRegularExpression('#class="layout arranjo-sidebar-left lateral-app lateral-small vao-medium alinha-start empilha-medium"#', $h);
        self::assertMatchesRegularExpression('#<nav[^>]* aria-label="Seções da conta"#', $h);
        self::assertMatchesRegularExpression('#<a[^>]* href="/painel-hospede/" aria-current="page"><svg#', $h, 'a página aberta fica marcada');
        self::assertSame(1, substr_count($h, 'aria-current="page"><svg'));
        self::assertMatchesRegularExpression('#direcao-horizontal celular-row" aria-label="Do menu"#', $h);
        self::assertStringNotContainsString('style=', $h);
        $css = self::css($h);
        self::assertMatchesRegularExpression('/@media \(min-width:? ?48rem\)\{.*lateral-app\.arranjo-sidebar-left>:first-child.*position:? ?sticky/s', $css);
        self::assertStringContainsString('@media print,(max-height: 26rem)', $css);
    }

    public function testStyleOfOneBlockBecomesAFileNeverAnAttribute(): void
    {
        $id = self::publish(['path' => '/estilo', 'blocks' => [
            self::text('Barra', 'barra') + ['style' => ['position' => 'top_bar', 'background' => 'primary']],
            self::text('Destaque', 'destaque') + ['style' => ['background' => ['from' => '#102030', 'to' => '#304050', 'angle' => 45], 'border' => 'thin', 'border_sides' => 'left', 'shadow' => 'medium', 'radius' => 'large', 'max_width' => 'medium', 'align' => 'center', 'phone' => ['padding' => 'small', 'text_align' => 'center'], 'hide_on' => ['tablet']]],
            ['id' => 'colunas', 'component' => 'core/layout', 'props' => ['arrangement' => '1-3'], 'children' => [self::text('Presa', 'presa') + ['style' => ['position' => 'sticky']], self::text('Texto')]],
            self::text('Comum', 'comum'),
            ['id' => 'chamada', 'component' => 'core/cta', 'props' => ['title' => 'Venha', 'tone' => 'primary', 'action' => ['label' => 'Ir', 'href' => '/estilo']], 'style' => ['background' => ['from' => '#102030', 'to' => '#304050'], 'width' => 'wide']],
            self::text('Fale com a gente', 'flutua') + ['style' => ['position' => 'floating']],
        ]]);
        $b = (new Browser(self::$site))->get('/estilo');
        $h = $b->body();
        $css = self::css($h);
        self::assertStringNotContainsString('style=', $h);
        self::assertSame(1, preg_match('/class="bloco k-core-text (e-[0-9a-f]{10})" id="destaque"/', $h, $m));
        self::assertStringContainsString('class="bloco k-core-text" id="comum"', $h, 'bloco sem estilo fica como sempre');
        self::assertMatchesRegularExpression('/(\.' . $m[1] . '){4}\{[^}]*background:linear-gradient\(45deg,#102030,#304050\)/', $css);
        self::assertMatchesRegularExpression('/(\.' . $m[1] . '){4}\{[^}]*border-left:1px solid var\(--linha\)/', $css);
        self::assertMatchesRegularExpression('/@media \(max-width: 39\.99rem\)\{(\.' . $m[1] . '){4}\{padding:calc\(1rem \* var\(--ritmo\)\);text-align:center;/', $css);
        self::assertStringContainsString('class="chamada tom-none"', $h, 'o fundo do bloco não fica por baixo de outro');
        self::assertSame(1, substr_count($h, ' data-barra '));
        self::assertMatchesRegularExpression('/\.miolo>(\.e-[0-9a-f]{10}){4}\{grid-column:larga;\}/', $css, 'a faixa só vale na grade da página');
        self::assertStringContainsString('style-src http://casa.example/assets/ http://casa.example/media/_estilo/;', str_replace('https://', 'http://', $b->header('Content-Security-Policy')) . ';', 'nenhum estilo solto passou a valer');
        self::assertStringContainsString('public', $b->header('Cache-Control'));

        // O estilo muda sozinho, aparece na diferença e pode ser desfeito.
        $cs = self::open();
        $o = self::$site->ok('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => [['op' => 'set', 'block' => 'destaque', 'path' => 'style.padding', 'value' => 'xlarge'], ['op' => 'unset', 'block' => 'destaque', 'path' => 'style.border']]]);
        $diff = (string) json_encode(self::$site->ok('changeset_get', ['changeset_id' => $cs]));
        self::assertStringContainsString('blocks.destaque.style.padding', $diff, (string) json_encode($o));
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('padding:calc(6rem * var(--ritmo))', self::css($b->get('/estilo')->body()));
        self::$site->ok('changeset_revert', ['changeset_id' => $cs]);
        self::assertSame($css, self::css($b->get('/estilo')->body()));
    }

    public function testPlacesOnTheScreenHaveLimits(): void
    {
        $two = self::refused([self::text('a') + ['style' => ['position' => 'floating']], self::text('b') + ['style' => ['position' => 'floating']]]);
        self::assertStringContainsString('only one block', (string) json_encode($two->data));
        $inside = self::refused([['component' => 'core/group', 'props' => [], 'children' => [self::text('a') + ['style' => ['position' => 'top_bar']]]]]);
        self::assertStringContainsString('top level', (string) json_encode($inside->data));
        self::refused([self::text('a') + ['style' => ['position' => 'sticky']]]);
        $free = self::refused([self::text('a') + ['style' => ['css' => 'position:fixed;inset:0']]]);
        self::assertStringContainsString('style.css', (string) json_encode($free->data));
        // O CSS de um componente do site continua sem poder prender nada à tela, e o HTML livre continua sem estilo.
        $o = self::$site->call('component_save', ['changeset_id' => self::open(), 'handle' => 'site/preso', 'label' => 'Preso', 'schema' => ['type' => 'object'], 'template' => '<p>x</p>', 'css' => 'p { position: fixed; inset: 0; }', 'example' => []]);
        self::assertSame('invalid_component', Data::str($o->data, 'error.code'));
        self::publish(['path' => '/livre', 'blocks' => [['component' => 'core/html', 'props' => ['html' => '<p style="position:fixed;inset:0" onclick="alert(1)">x</p><style>body{display:none}</style><script>alert(1)</script>']]]]);
        $h = (new Browser(self::$site))->get('/livre')->body();
        self::assertStringNotContainsString('position:fixed', $h);
        self::assertStringNotContainsString('alert(1)', $h);
    }

    public function testStyleOfOnePage(): void
    {
        $cs = self::open();
        $o = self::$site->call('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'x', 'path' => '/x', 'page_style' => ['background' => ['from' => '#000000', 'to' => '#ffffff'], 'width' => 'huge']]);
        self::assertStringContainsString('page_style.background', (string) json_encode($o->data));
        self::assertStringContainsString('page_style.width', (string) json_encode($o->data));
        $id = self::publish(['path' => '/campanha', 'page_style' => ['background' => ['from' => '#0b1d3a', 'to' => '#1d3b6a'], 'width' => 'narrow', 'spacing' => 'airy'], 'blocks' => [self::text('Oi')]]);
        self::publish(['path' => '/sem-estilo', 'blocks' => [self::text('Oi')]]);
        $b = new Browser(self::$site);
        $css = self::css($b->get('/campanha')->body());
        self::assertMatchesRegularExpression('/:root:root:root\{--fundo:#0b1d3a;.*--texto:#[0-9a-f]{6};.*--largura:60rem;--ritmo:1\.3;\}body\{background:linear-gradient\(180deg,#0b1d3a,#1d3b6a\);\}/', $css);
        self::assertStringNotContainsString(':root:root:root', self::css($b->get('/sem-estilo')->body()));
        self::assertSame('narrow', Data::str(self::$site->ok('content_get', ['entry_id' => $id]), 'page_style.width'));
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'page_style' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringNotContainsString(':root:root:root', self::css($b->get('/campanha')->body()));
    }

    public function testExactTitle(): void
    {
        self::publish(['path' => '/titulo-comum', 'title' => 'Quartos']);
        self::publish(['path' => '/titulo-exato', 'title' => 'Quartos', 'seo' => ['title' => 'Quartos na serra com café da manhã', 'title_exact' => true]]);
        $id = self::publish(['path' => '/so-exato', 'title' => 'Sem sufixo', 'seo' => ['title_exact' => true]]);
        $b = new Browser(self::$site);
        self::assertMatchesRegularExpression('#<title>Quartos \| [^<]+</title>#', $b->get('/titulo-comum')->body());
        self::assertStringContainsString('<title>Quartos na serra com café da manhã</title>', $b->get('/titulo-exato')->body());
        self::assertStringContainsString('<title>Sem sufixo</title>', $b->get('/so-exato')->body());
        self::assertTrue(Data::bool(self::$site->ok('content_get', ['entry_id' => $id]), 'seo.title_exact'));
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'seo' => ['title_exact' => false]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('<title>Sem sufixo | ', $b->get('/so-exato')->body());
    }

    public function testRedirectGoesOnlyWhereTheContentSays(): void
    {
        self::publish(['path' => '/obrigado', 'blocks' => [['component' => 'core/redirect', 'props' => ['to' => 'https://pagamento.example/checkout?plano=anual', 'button' => 'Abrir o pagamento', 'delay' => 5, 'keep_campaign' => true, 'keep_params' => ['oppref']]]]]);
        self::publish(['path' => '/direto', 'blocks' => [['component' => 'core/redirect', 'props' => ['to' => '/obrigado', 'button' => 'Continuar', 'delay' => 0]]]]);
        $b = new Browser(self::$site);
        $h = $b->get('/obrigado?oppref=abc&to=https://golpe.example&utm_source=x')->body();
        self::assertStringNotContainsString('golpe.example', $h);
        self::assertStringContainsString('href="https://pagamento.example/checkout?plano=anual" data-ir-destino', $h);
        self::assertStringContainsString('data-ir="5" data-ir-campanha="1" data-ir-parametros="oppref"', $h);
        self::assertStringContainsString('{n}', $h, 'a contagem é escrita pelo script');
        self::assertStringNotContainsString('http-equiv="refresh"', $h, 'com tempo para ler, sem script só o botão leva');
        self::assertStringContainsString('<noscript><meta http-equiv="refresh" content="0;url=/obrigado/"></noscript></head>', $b->get('/direto')->body());
        foreach (['http://sem-cifra.example', 'javascript:alert(1)', '//golpe.example', '#topo', 'mailto:a@b.example'] as $to) {
            self::refused([['component' => 'core/redirect', 'props' => ['to' => $to, 'button' => 'Ir']]]);
        }
        self::refused([['component' => 'core/redirect', 'props' => ['to' => '/a', 'button' => 'Ir', 'keep_params' => ['a b']]]]);
        self::refused([['component' => 'core/redirect', 'props' => ['to' => '/a', 'button' => 'Ir']], ['component' => 'core/redirect', 'props' => ['to' => '/b', 'button' => 'Ir']]]);
        // Na prévia ninguém sai do lugar, e a página que aponta para ela mesma é avisada.
        $cs = self::open();
        $o = self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Volta', 'path' => '/volta', 'blocks' => [['component' => 'core/redirect', 'props' => ['to' => '/volta?x=1', 'button' => 'Ir', 'delay' => 0]]]]);
        self::assertStringContainsString('points to the page itself', implode(' ', Data::strings($o, 'warnings')));
        $p = (new Browser(self::$site))->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/volta']), 'url'));
        self::assertStringContainsString('data-ir-destino', $p->body());
        self::assertStringNotContainsString('http-equiv="refresh"', $p->body());
    }

    /** O que já existia continua com o mesmo conteúdo gravado e o mesmo HTML. */
    public function testOldPagesDoNotChange(): void
    {
        $id = self::publish(['path' => '/antiga', 'blocks' => [self::text('Oi', 'oi'), ['id' => 'itens', 'component' => 'core/cards', 'props' => ['items' => [['title' => 'A', 'icon' => 'nome-que-nunca-existiu']]]]]]);
        $raw = Data::str(self::db()->row('SELECT r.payload FROM {objects} o JOIN {revisions} r ON r.id = o.published_revision_id WHERE o.public_id = ?', [$id]) ?? [], 'payload');
        foreach (['style', 'page_style', 'title_exact'] as $k) {
            self::assertStringNotContainsString('"' . $k . '"', $raw);
        }
        self::assertStringContainsString('<div class="bloco k-core-text" id="oi">', (new Browser(self::$site))->get('/antiga')->body());
    }
}
