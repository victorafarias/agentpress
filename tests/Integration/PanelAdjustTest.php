<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Http\Headers;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** O que se ajusta na tela segue o caminho do agente: fica no histórico, pode ser desfeito e não perde o que a tela não mostra. */
final class PanelAdjustTest extends IntegrationTestCase
{
    private static CasaAroeira $casa;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$casa = CasaAroeira::build(self::$site);
        self::$site->get(Users::class)->create('vera@example.com', 'Vera', Site::PASSWORD, 'viewer', 'pt-BR');
    }

    /**
     * Os campos de um formulário da tela, como o navegador os enviaria.
     *
     * @return array<string, mixed>
     */
    private static function fields(Browser $b, string $action): array
    {
        return $b->form($action);
    }

    /** @return array<string, mixed> */
    private static function entry(string $path): array
    {
        return self::$site->ok('content_get', ['entry_id' => self::$casa->entries[$path]]);
    }

    private static function site(string $path): string
    {
        return (new Browser(self::$site))->get($path)->body();
    }

    public function testAdjustsAPageAndUndoes(): void
    {
        $id = self::$casa->entries['/a-casa'];
        $at = "/painel/conteudo/$id";
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString($at . '/ajustar', $b->body());
        $b->get($at . '/ajustar');
        $before = self::entry('/a-casa');
        $in = self::fields($b, $at . '/ajustar');
        // Salvar sem mexer em nada não muda a página.
        self::assertSame(303, $b->post($at . '/ajustar', $in, [], false)->status(), $b->text());
        self::assertSame($before['blocks'], self::entry('/a-casa')['blocks']);
        self::assertSame(array_diff_key($before, ['revision' => 1, 'updated_at' => 1, 'versions' => 1]), array_diff_key(self::entry('/a-casa'), ['revision' => 1, 'updated_at' => 1, 'versions' => 1]));

        $in = self::fields($b->get($at . '/ajustar'), $at . '/ajustar');
        $new = ['hide_footer' => '1', 'seo_title' => 'A casa por dentro', 'title_exact' => '1', 'page_style' => ['background' => '_propria', 'background_propria' => '#0b1d3a', 'background_to' => 'primary', 'angle' => '90', 'width' => 'narrow', 'text' => '', 'spacing' => '']];
        self::assertStringContainsString('Mudança no ar', $b->post($at . '/ajustar', $new + $in)->text());
        $h = self::site('/a-casa');
        self::assertStringContainsString('<title>A casa por dentro</title>', $h);
        self::assertStringNotContainsString('site-rodape', $h);
        self::assertStringContainsString('site-topo', $h);
        $e = self::entry('/a-casa');
        self::assertEquals(['from' => '#0b1d3a', 'to' => 'primary', 'angle' => 90], Data::map($e, 'page_style.background'));
        self::assertSame(Data::str($before, 'seo.description'), Data::str($e, 'seo.description'), 'o que a tela não mostra continua');
        self::assertStringContainsString('Ajuste da página A casa', $b->get('/painel/historico')->text());
        self::assertStringContainsString('Rita', $b->text());

        // A tela aberta antes da mudança não passa por cima dela.
        self::assertSame(422, $b->post($at . '/ajustar', $in)->status());
        self::assertStringContainsString('enquanto a tela estava aberta', $b->text());
        $in = self::fields($b->get($at . '/ajustar'), $at . '/ajustar');
        self::assertSame(422, $b->post($at . '/ajustar', ['page_style' => ['background' => '_propria', 'background_propria' => '#000000', 'background_to' => '_propria', 'background_to_propria' => '#ffffff']] + $in)->status());
        self::assertStringContainsString('nenhum texto fica fácil de ler', $b->text());

        preg_match('#/painel/historico/([0-9A-Z]{26})#', $b->get('/painel/historico')->body(), $m);
        $b->post('/painel/historico/' . ($m[1] ?? '') . '/desfazer');
        self::assertStringContainsString('site-rodape', self::site('/a-casa'));
    }

    public function testAdjustsAddsAndRemovesBlocks(): void
    {
        $id = self::$casa->entries['/'];
        $at = "/painel/conteudo/$id";
        $b = (new Browser(self::$site))->login()->get($at . '/blocos/incluido');
        $before = Data::maps(self::entry('/'), 'blocks');
        $in = self::fields($b, $at . '/blocos/incluido');
        self::assertSame(Data::str($before[2], 'props.items.0.title'), Data::str($in, 'props.items.0.title'), 'o texto dos cartões está na tela');
        $style = ['background' => 'surface', 'padding' => 'large', 'border' => 'thin', 'hide_on' => ['phone'], 'position' => 'floating', 'corner' => 'bottom_left', 'tablet' => ['padding' => 'small']];
        self::assertSame(303, $b->post($at . '/blocos/incluido', ['style' => $style] + $in, [], false)->status(), $b->text());
        $after = Data::maps(self::entry('/'), 'blocks');
        self::assertSame($before[2]['props'], $after[2]['props']);
        self::assertEquals(['background' => 'surface', 'padding' => 'large', 'border' => 'thin', 'position' => 'floating', 'corner' => 'bottom_left', 'hide_on' => ['phone'], 'tablet' => ['padding' => 'small']], $after[2]['style']);
        self::assertSame([$before[0], $before[1], $before[3]], [$after[0], $after[1], $after[3]]);

        $new = $at . '/novo-bloco';
        $in = self::fields($b->get($new . '?componente=core/redirect'), $new);
        self::assertSame('5', Data::str($in, 'props.delay'));
        self::assertSame(422, $b->post($new, $in)->status(), 'sem destino');
        self::assertStringContainsString('Leva para: falta preencher.', $b->text());
        $props = ['to' => '/contato', 'button' => 'Falar agora', 'delay' => '0', 'keep_params' => 'oppref, vendedor'] + Data::map($in, 'props');
        self::assertSame(303, $b->post($new, ['props' => $props, 'lugar' => 'inicio'] + $in, [], false)->status(), $b->text());
        $first = Data::maps(self::entry('/'), 'blocks')[0];
        self::assertSame('core/redirect', $first['component']);
        self::assertEquals(['to' => '/contato', 'button' => 'Falar agora', 'delay' => 0, 'keep_params' => ['oppref', 'vendedor'], 'automatic' => true], Data::map($first, 'props') + ['automatic' => true]);
        self::assertStringContainsString('content="0;url=/contato/"', self::site('/'));
        $block = $at . '/blocos/' . Data::str($first, 'id');
        self::assertSame(303, $b->post($block, ['acao' => 'tirar'] + self::fields($b->get($block), $block), [], false)->status(), $b->text());
        self::assertCount(4, Data::maps(self::entry('/'), 'blocks'));

        // Navegação com linhas: as em branco não entram.
        $in = self::fields($b->get($new . '?componente=core/nav'), $new);
        $items = [['label' => 'Quartos', 'href' => '/quartos', 'icon' => 'star'], ['label' => '', 'href' => '', 'icon' => 'star'], ['label' => 'Contato', 'href' => '/contato', 'icon' => '']];
        self::assertSame(303, $b->post($new, ['props' => ['label' => 'Atalhos', 'items' => $items] + Data::map($in, 'props')] + $in, [], false)->status(), $b->text());
        $blocks = Data::maps(self::entry('/'), 'blocks');
        self::assertSame([['label' => 'Quartos', 'href' => '/quartos', 'icon' => 'star'], ['label' => 'Contato', 'href' => '/contato']], array_map(static function (array $i): array {
            return array_replace(array_intersect_key(['label' => '', 'href' => '', 'icon' => ''], $i), $i);
        }, Data::maps($blocks[count($blocks) - 1], 'props.items')));
        self::assertSame(404, $b->get($new . '?componente=core/html')->status());
        self::assertSame(404, $b->get($at . '/blocos/nao-existe')->status());
    }

    public function testDesignScreenSavesVariantFontAndIcon(): void
    {
        $at = '/painel/aparencia/ajustes';
        $b = (new Browser(self::$site))->login()->get($at);
        $dark = ['background' => '#101418', 'surface' => '#1a2026', 'text' => '#f2f4f6', 'text_soft' => '#b8c0c8', 'line' => '#3a444e', 'primary' => '#7fc8a0', 'on_primary' => '#0c1410', 'accent' => '#c9d8b6', 'on_accent' => '#22301f'];
        self::assertStringContainsString('Mudança no ar', $b->post($at, ['acao' => 'variante', 'nome' => 'noite'] + $dark)->text());
        self::assertSame(422, $b->post($at, ['acao' => 'variante', 'nome' => 'ruim', 'text' => '#eeeeee', 'background' => '#ffffff'] + $dark)->status());
        self::assertStringContainsString('não dá para ler', $b->text());
        $b->post($at, ['acao' => 'letras', 'titulos' => 'inter', 'texto' => 'inter']);
        $t = self::$site->ok('theme_get');
        self::assertSame(['#101418', 'inter'], [Data::str($t, 'theme.variants.noite.color.background'), Data::str($t, 'theme.type.heading')]);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0h9" onclick="alert(1)"/></svg>';
        self::assertStringContainsString('<path d="M0 0h9"/>', $b->post($at, ['acao' => 'icone', 'nome' => 'traco', 'svg' => $svg, 'cor' => 'current'])->body());
        self::assertStringNotContainsString('alert(1)', $b->body());
        self::assertSame(422, $b->post($at, ['acao' => 'icone', 'nome' => 'star', 'svg' => $svg])->status());
        self::assertStringContainsString('Mudança no ar', $b->post($at, ['acao' => 'tirar-icone', 'nome' => 'traco'])->text());
        self::assertSame(422, $b->post($at, ['acao' => 'fonte', 'origem' => 'google', 'familia' => 'Lora', 'pesos' => '400', 'reserva' => 'serif'])->status(), 'o Google Fonts está desligado');
        $b->post('/painel/pessoas/integracoes', ['acao' => 'fontes', 'provider' => 'google']);
        self::assertStringContainsString('Lora', $b->post($at, ['acao' => 'fonte', 'origem' => 'google', 'familia' => 'Lora', 'pesos' => '400 700', 'reserva' => 'serif'])->text());
        self::assertSame(200, $b->get($at . '?variante=noite')->status());
        self::assertStringContainsString('value="#101418"', $b->body());
    }

    public function testFormScreenKeepsWhatItDoesNotShow(): void
    {
        $s = self::$site;
        $s->get(Settings::class)->set('forms.remote_hosts', 'api.exemplo.com.br');
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Cadastro']), 'changeset_id');
        $s->ok('form_save', ['changeset_id' => $cs, 'form' => 'cadastro', 'name' => 'Cadastro', 'fields' => [['name' => 'celular', 'type' => 'phone', 'label' => 'Celular', 'mask' => '(00) 00000-0000', 'required' => true], ['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true]], 'notify' => ['rita@example.com'],
            'remote_action' => ['url' => 'https://api.exemplo.com.br/a', 'headers' => ['X-Origem' => 'site'], 'body' => ['tel' => '{celular|digits}'], 'timeout' => 5]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $at = '/painel/pessoas/formularios/cadastro';
        $b = (new Browser($s))->login();
        self::assertStringContainsString('api.exemplo.com.br', $b->get('/painel/pessoas/formularios')->text());
        $before = Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0];
        $in = self::fields($b->get($at), $at);
        self::assertSame(303, $b->post($at, $in, [], false)->status(), $b->text());
        self::assertEquals($before, Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0], 'salvar sem mexer não muda nada');

        $fields = Data::maps($in, 'fields');
        $fields[1]['order'] = '5';
        $fields[2] = ['name' => '', 'label' => 'Quer novidades?', 'type' => 'checkbox', 'order' => '40'];
        self::assertSame(303, $b->post($at, ['fields' => $fields, 'format' => 'form', 'redirect' => 'https://app.exemplo.com.br/ok', 'params' => 'oppref', 'campaign' => '1'] + $in, [], false)->status(), $b->text());
        $after = Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0];
        self::assertSame(['email', 'celular', 'quer_novidades'], array_column(Data::maps($after, 'fields'), 'name'));
        self::assertSame('(00) 00000-0000', Data::maps($after, 'fields')[1]['mask']);
        self::assertEquals(['url' => 'https://api.exemplo.com.br/a', 'format' => 'form', 'headers' => ['X-Origem' => 'site'], 'body' => ['tel' => '{celular|digits}'], 'timeout' => 5], $after['remote_action']);
        self::assertSame(['https://app.exemplo.com.br/ok', ['oppref'], true, ['rita@example.com']], [$after['redirect'], $after['redirect_params'], $after['redirect_preserve_query'], $after['notify']]);

        // Destino não liberado e verificação sem chave: explicados na tela, sem gravar.
        self::assertSame(422, $b->post($at, ['url' => 'https://outro.example/x'] + $in)->status());
        self::assertStringContainsString('o domínio precisa estar liberado', $b->text());
        self::assertSame(422, $b->post($at, ['captcha' => '1'] + $in)->status());
        $b->post('/painel/pessoas/integracoes', ['acao' => 'turnstile', 'site_key' => '1x00AA', 'turnstile_secret' => 'segredo-turnstile-123']);
        self::assertStringNotContainsString('segredo-turnstile-123', $b->body());
        self::assertSame(303, $b->post($at, ['captcha' => '1'] + $in, [], false)->status(), $b->text());

        $new = '/painel/pessoas/formularios/novo';
        $in = self::fields($b->get($new), $new);
        self::assertSame(422, $b->post($new, $in)->status(), 'sem campos');
        self::assertSame(303, $b->post($new, ['name' => 'Novo', 'fields' => [['label' => 'Seu nome', 'type' => 'text', 'required' => '1']]] + $in, [], false)->status(), $b->text());
        self::assertStringEndsWith('/painel/pessoas/formularios/novo-2?ok=adjusted', $b->header('Location'));
    }

    public function testRedirectsScreen(): void
    {
        $at = '/painel/conteudo/redirecionamentos';
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString('Nenhum redirecionamento', $b->text());
        $in = self::fields($b, $at);
        $play = 'https://play.google.com/store/apps/details?id=br.exemplo.app';
        self::assertSame(303, $b->post($at, ['acao' => 'salvar', 'de' => '/app', 'para' => $play, 'mapa' => 'referrer = oppref={oppref}'] + array_diff_key($in, ['repassar' => 1]), [], false)->status(), $b->text());
        $r = (new Browser(self::$site))->get('/app?oppref=XYZ', [], false);
        self::assertSame([301, $play . '&referrer=oppref%3DXYZ'], [$r->status(), $r->header('Location')]);
        self::assertStringContainsString('referrer=oppref={oppref}', str_replace(' ', '', $b->get($at)->text()));

        // Salvar sem mexer não muda nada; as regras por aparelho são do agente e continuam.
        self::$site->ok('redirect_save', ['from' => '/loja', 'to' => '/contato', 'permanent' => false, 'rules' => [['match' => ['device' => 'android'], 'to' => $play]]]);
        $list = static fn (): array => array_column(Data::maps(self::$site->ok('redirect_list'), 'redirects'), null, 'from')['/loja'];
        $before = $list();
        self::assertSame(303, $b->post($at, ['acao' => 'salvar'] + self::fields($b->get($at . '?de=/loja'), $at), [], false)->status(), $b->text());
        self::assertEquals($before, $list());
        self::assertSame(422, $b->post($at, ['acao' => 'salvar', 'de' => '/x', 'para' => $play, 'mapa' => 'referrer = fixo'] + $in)->status());
        self::assertSame(422, $b->post($at, ['acao' => 'salvar', 'de' => '/x', 'para' => ''] + $in)->status());
        self::assertSame(303, $b->post($at, ['acao' => 'tirar', 'de' => '/app', '_csrf' => $in['_csrf']], [], false)->status());
        self::assertSame(404, (new Browser(self::$site))->get('/app')->status());
        self::assertSame(403, (new Browser(self::$site))->login('vera@example.com')->get($at)->status());
    }

    public function testColorsSwitchAndLogo(): void
    {
        $at = '/painel/aparencia/ajustes';
        $theme = static fn (): array => Data::map(self::$site->again()->ok('theme_get'), 'theme');
        $b = (new Browser(self::$site))->login()->get($at);
        $csrf = ['_csrf' => $b->csrf()];
        $before = Data::map($theme(), 'color');
        // Salvar as cores como estão não cria uma cor de link: ela continua junto com a dos botões.
        $same = $before + ['link' => $before['primary']];
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'cores'] + $same, [], false)->status(), $b->text());
        self::assertEquals($before, Data::map($theme(), 'color'));
        $new = ['background' => '#ffffff', 'surface' => '#f4f7f4', 'primary' => '#23f91f', 'on_primary' => '#052b04', 'link' => '#0d7a12'] + $same;
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'cores', 'link' => '#23f91f'] + $new)->status(), 'link ilegível');
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'cores'] + $new, [], false)->status(), $b->text());
        self::assertSame('#0d7a12', Data::map($theme(), 'color')['link']);

        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'variante', 'nome' => 'escura', 'background' => '#0b120b', 'surface' => '#141d14', 'text' => '#f1f5f1', 'text_soft' => '#b5c0b5', 'line' => '#334033', 'link' => '#5ff25c'], [], false)->status(), $b->text());
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'troca', 'de' => 'default', 'para' => 'default', 'inicio' => 'page'])->status());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'troca', 'de' => 'default', 'para' => 'escura', 'inicio' => 'system'], [], false)->status(), $b->text());
        self::assertEquals(['between' => ['default', 'escura'], 'start' => 'system'], $theme()['switch']);
        self::assertStringContainsString('data-inicio="system"', self::site('/'));
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'troca', 'de' => '', 'para' => '', 'inicio' => 'page'], [], false)->status());
        self::assertArrayNotHasKey('switch', $theme());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'cores'] + $same, [], false)->status(), $b->text());
        self::assertEquals($before, Data::map($theme(), 'color'));
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'marca', 'logo' => '', 'logo_escuro' => ''], [], false)->status(), $b->text());
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'marca', 'logo' => '', 'logo_escuro' => 'nao-existe'])->status());
    }

    public function testHeaderCookieButtonAndSiteCss(): void
    {
        $at = '/painel/aparencia/ajustes';
        $theme = static fn (): array => Data::map(self::$site->again()->ok('theme_get'), 'theme');
        $b = (new Browser(self::$site))->login()->get($at);
        $csrf = ['_csrf' => $b->csrf()];
        $button = ['position' => 'footer', 'show' => 'icon', 'size' => 'medium', 'shadow' => 'small', 'background' => '', 'offset_bottom' => '16', 'offset_side' => '16', 'label' => '', 'with_bottom_bar' => 'rise', 'other_buttons' => 'hide'];
        $header = ['header' => 'side', 'header_position' => 'static', 'top_space' => 'normal'];
        $before = $theme();
        // Salvar sem mexer em nada não muda o tema.
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'cabecalho'] + $header, [], false)->status(), $b->text());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => $button], [], false)->status(), $b->text());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'css', 'base_css' => '', 'css' => ''], [], false)->status(), $b->text());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'modelo', 'modelo' => 'page', 'proprio' => ['header_position' => '', 'top_space' => '']], [], false)->status(), $b->text());
        self::assertEquals($before, $theme());

        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'cabecalho', 'header_position' => 'sticky', 'top_space' => 'small'] + $header, [], false)->status(), $b->text());
        self::assertSame(['sticky', 'small'], [Data::str($theme(), 'shape.header_position'), Data::str($theme(), 'shape.top_space')]);
        self::assertStringContainsString('data-cabecalho="sticky"', self::site('/a-casa'));
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'cabecalho', 'header_position' => 'solto'] + $header)->status());
        self::assertStringContainsString('Escolha uma das opções da lista.', $b->text());

        // Um tipo de página tem o próprio cabeçalho, e a lista diz qual em palavras.
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'modelo', 'modelo' => 'page', 'proprio' => ['header_position' => 'fixed', 'top_space' => 'none']], [], false)->status(), $b->text());
        // Sem conferir a ordem: o MySQL guarda as chaves de um JSON na ordem dele.
        self::assertEquals(['header_position' => 'fixed', 'top_space' => 'none'], Data::map($theme(), 'templates.page'));
        self::assertStringContainsString('data-cabecalho="fixed"', self::site('/a-casa'));
        $h = $b->get($at . '?modelo=page')->body();
        self::assertStringContainsString('Quando a página rola: O cabeçalho flutua por cima da página. Espaço acima do conteúdo: Nenhum', $b->text());
        self::assertMatchesRegularExpression('#name="proprio\[header_position\]"[^>]*>.*?<option value="fixed" selected>#', $h);
        self::assertStringContainsString('<option value="archive:post">Listagem de Posts</option>', $h);
        foreach (['layout' => 'fixed', 'nada disso' => 'fixed', 'page' => 'solto'] as $kind => $position) {
            self::assertSame(422, $b->post($at, $csrf + ['acao' => 'modelo', 'modelo' => $kind, 'proprio' => ['header_position' => $position, 'top_space' => '']])->status(), $kind);
            self::assertStringContainsString('Escolha um tipo de página e uma das opções da lista.', $b->text());
        }
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'tirar-modelo', 'modelo' => 'page'], [], false)->status(), $b->text());
        self::assertArrayNotHasKey('templates', $theme());
        self::assertStringContainsString('data-cabecalho="sticky"', self::site('/a-casa'));

        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => ['position' => 'bottom_left', 'background' => '#112233', 'offset_bottom' => '90'] + $button], [], false)->status(), $b->text());
        self::assertSame(['bottom_left', '#112233', 90], [Data::str($theme(), 'cookie_button.position'), Data::str($theme(), 'cookie_button.background'), Data::int($theme(), 'cookie_button.offset_bottom')]);
        self::assertStringContainsString('reabrir-esquerda', self::site('/a-casa'));
        $h = $b->get($at)->body();
        self::assertStringContainsString('<option value="bottom_left" selected>Preso embaixo, à esquerda</option>', $h);
        self::assertMatchesRegularExpression('#name="cookie\[offset_bottom\]"[^>]*value="90"|value="90"[^>]*name="cookie\[offset_bottom\]"#', $h);
        foreach (['muito', '900'] as $bad) {
            self::assertSame(422, $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => ['position' => 'bottom_right', 'offset_bottom' => $bad] + $button])->status());
            self::assertStringContainsString('A distância de baixo vai de 0 a 200 pixels', $b->text());
            self::assertStringContainsString('<option value="bottom_right" selected>', $b->body(), 'o que a pessoa escolheu continua na tela');
        }
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => ['position' => 'bottom_left', 'background' => 'transparent', 'label' => 'Rever cookies', 'with_bottom_bar' => 'other_side', 'other_buttons' => 'keep'] + $button], [], false)->status(), $b->text());
        self::assertSame(['transparent', 'Rever cookies', 'other_side', 'keep'], array_map(static fn (string $k): string => Data::str($theme(), "cookie_button.$k"), ['background', 'label', 'with_bottom_bar', 'other_buttons']));
        $h = $b->get($at)->body();
        self::assertStringContainsString('<option value="transparent" selected>Sem fundo</option>', $h);
        self::assertMatchesRegularExpression('#name="cookie\[label\]"[^>]*value="Rever cookies"[^>]*maxlength="60"#', $h);
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => ['label' => str_repeat('a', 61)] + $button])->status());
        self::assertStringContainsString('O texto tem até 60 letras', $b->text());

        // O CSS recusado diz a linha e continua escrito no campo. O que está no ar não muda.
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'css', 'css' => ".botao { border-radius: 4px; }\r\n"], [], false)->status(), $b->text());
        self::assertSame('.botao { border-radius: 4px; }', Data::str($theme(), 'custom_css'));
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'css', 'css' => ".a { color: red; }\n.b { position: fixed; } /* </b> */"])->status());
        self::assertStringContainsString('há um problema na linha 2 do CSS', $b->text(), 'o fim de um elemento de HTML também tem linha');
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'css', 'css' => ".a { color: red; }\n.b { position: fixed; }"])->status());
        self::assertStringContainsString('há um problema na linha 2 do CSS', $b->text());
        self::assertStringContainsString('.b { position: fixed; }</textarea>', $b->body());
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'css', 'css' => str_repeat(".a { color: red; }\n", 3400)])->status());
        self::assertStringContainsString('o CSS de ajustes passa de 60 KB', $b->text());
        self::assertSame('.botao { border-radius: 4px; }', Data::str($theme(), 'custom_css'));
        // A folha de base tem o próprio campo e o próprio erro, e a outra não se perde com o erro dela.
        self::assertSame(422, $b->post($at, $csrf + ['acao' => 'css', 'base_css' => "h2 { margin: 0; }\nh3 { position: fixed; }", 'css' => '.botao { border-radius: 9px; }'])->status());
        self::assertStringContainsString('há um problema na linha 2 do CSS de base', $b->text());
        self::assertStringContainsString('h3 { position: fixed; }</textarea>', $b->body());
        self::assertStringContainsString('.botao { border-radius: 9px; }</textarea>', $b->body());
        self::assertSame(303, $b->post($at, $csrf + ['acao' => 'css', 'base_css' => 'h2 { margin: 0; }', 'css' => ''], [], false)->status(), $b->text());
        self::assertSame(['h2 { margin: 0; }', ''], [Data::str($theme(), 'base_css'), Data::str($theme(), 'custom_css')]);
        self::assertStringContainsString('Mudança no ar', $b->post($at, $csrf + ['acao' => 'css', 'css' => ''])->text());
        $b->post($at, $csrf + ['acao' => 'cabecalho'] + $header);
        $b->post($at, $csrf + ['acao' => 'botao-cookies', 'cookie' => $button]);
        self::assertEquals($before, $theme());

        // O espaço do topo de uma página, na tela dela.
        $id = self::$casa->entries['/a-casa'];
        $in = self::fields($b->get("/painel/conteudo/$id/ajustar"), "/painel/conteudo/$id/ajustar");
        self::assertStringContainsString('Espaço acima do conteúdo', $b->text());
        self::assertSame(303, $b->post("/painel/conteudo/$id/ajustar", array_replace_recursive($in, ['page_style' => ['top_space' => 'none', 'header_position' => 'fixed']]), [], false)->status(), $b->text());
        self::assertSame('none', Data::str(self::entry('/a-casa'), 'page_style.top_space'));
        self::assertStringContainsString('data-cabecalho="fixed"', self::site('/a-casa'));
        $b->post("/painel/conteudo/$id/ajustar", array_replace_recursive(self::fields($b->get("/painel/conteudo/$id/ajustar"), "/painel/conteudo/$id/ajustar"), ['page_style' => ['top_space' => '', 'header_position' => '']]));
        self::assertArrayNotHasKey('page_style', self::entry('/a-casa'));
    }

    public function testNewOptionsOfTheForms(): void
    {
        $s = self::$site;
        $s->get(Settings::class)->set('forms.remote_hosts', 'api.exemplo.com.br');
        $s->get(Settings::class)->set('forms.turnstile_site_key', '1x00AA');
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Conta']), 'changeset_id');
        $s->ok('form_save', ['changeset_id' => $cs, 'form' => 'conta', 'name' => 'Conta', 'fields' => [['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true]], 'redirect' => '/contato', 'captcha' => 'turnstile', 'captcha_mode' => 'forward',
            'redirect_state' => ['via' => 'session', 'values' => ['email' => '{email}', 'passo' => '{response:nextStep}']],
            'remote_action' => ['url' => 'https://api.exemplo.com.br/a', 'headers' => ['X-Client-Platform' => 'web'], 'body' => ['email' => '{email}', 'token' => '{turnstile_token}', 'fbc' => '{cookie:_fbc}', 'page' => '{page_url}'], 'on_status' => ['409' => ['message' => 'Já tem conta.', 'link_label' => 'Entrar', 'link_url' => '/entrar']]]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $form = static fn (): array => Data::maps($s->ok('form_list', ['form' => 'conta']), 'forms')[0];
        $at = '/painel/pessoas/formularios/conta';
        $b = (new Browser($s))->login();
        $before = $form();
        $in = self::fields($b->get($at), $at);
        self::assertSame(303, $b->post($at, $in, [], false)->status(), $b->text());
        self::assertEquals($before, $form(), 'salvar sem mexer não muda nada');

        $more = Data::toMap($in['situacoes'] ?? null);
        $more[array_key_last($more)] = ['status' => '429', 'message' => 'Espere um pouco.', 'link_label' => '', 'link_url' => ''];
        self::assertSame(303, $b->post($at, ['situacoes' => $more, 'cabecalhos' => '{"X-Clique": "{cookie:casa_gclid}"}'] + $in, [], false)->status(), $b->text());
        self::assertEqualsCanonicalizing(['409', '429'], array_map(strval(...), array_keys(Data::map($form(), 'remote_action.on_status'))));
        self::assertSame(['X-Clique' => '{cookie:casa_gclid}'], Data::map($form(), 'remote_action.headers'));
        foreach ([['corpo' => '{"email": '], ['cabecalhos' => '{"X-A": "{cookie:PHPSESSID}"}'], ['corpo' => '{"email": "{email}"}'], ['captcha_mode' => 'check']] as $bad) {
            self::assertSame(422, $b->post($at, $bad + $in)->status(), (string) json_encode($bad));
        }
    }

    public function testFilesScreen(): void
    {
        $at = '/painel/conteudo/arquivos';
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString('Nenhum arquivo', $b->text());
        $im = imagecreatetruecolor(40, 30);
        self::assertNotFalse($im);
        $file = tempnam(sys_get_temp_dir(), 'ap');
        self::assertIsString($file);
        imagepng($im, $file, 1);
        $b->files = ['arquivo' => new UploadedFile($file, 'marca.png', null, null, true)];
        self::assertStringContainsString('Arquivo enviado', $b->post($at, ['alt' => 'Marca', 'original' => '1'])->text());
        self::assertStringContainsString('Original preservado', $b->text());
        self::assertSame(422, $b->post($at, ['alt' => ''])->status(), 'sem arquivo');
    }

    /** Selo, faixa, foto de fundo, textos por parâmetro e janela: o que o agente faz por ferramenta, a tela também faz. */
    public function testNewOptionsOfTheBlocks(): void
    {
        $id = self::$casa->entries['/a-casa'];
        $at = "/painel/conteudo/$id";
        $b = (new Browser(self::$site))->login();
        $new = $at . '/novo-bloco';
        foreach (['core/theme-toggle' => [], 'core/chat-demo' => ['label' => 'Pergunte', 'answer' => 'Boa pergunta.']] as $component => $props) {
            $in = self::fields($b->get($new . '?componente=' . $component), $new);
            self::assertSame(303, $b->post($new, ['props' => $props + Data::map($in, 'props'), 'lugar' => 'fim'] + $in, [], false)->status(), $component . ' ' . $b->text());
        }
        $blocks = Data::maps(self::entry('/a-casa'), 'blocks');
        self::assertSame(['core/theme-toggle', 'core/chat-demo'], array_slice(array_column($blocks, 'component'), -2));

        // Tudo que a tela mostra de um bloco volta igual quando se salva sem mexer.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Blocos', 'reason' => 'Teste.']), 'changeset_id');
        $im = imagecreatetruecolor(1200, 700);
        ob_start();
        imagepng($im);
        $photo = self::$site->get(\AgentPress\Media\MediaLibrary::class)->add((string) ob_get_clean(), 'capa.png', 'Capa', '', null, \AgentPress\Audit\Actor::system())->publicId;
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id, 'blocks' => [
            ['id' => 'faixa', 'component' => 'core/cards', 'props' => ['layout' => 'marquee', 'speed' => 'slow', 'items' => [['title' => 'Aquino', 'text' => 'Um texto', 'badge' => 'Em breve'], ['title' => 'Agostinho']]], 'keep_campaign' => true],
            ['id' => 'capa', 'component' => 'core/group', 'props' => new \stdClass(), 'style' => ['background_image' => ['media' => $photo, 'overlay' => ['color' => ['from' => '#052b04', 'to' => '#000000', 'angle' => 90], 'opacity' => 80], 'position' => 'top'], 'min_height' => 'screen'], 'children' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']]]],
            ['id' => 'topo', 'component' => 'core/hero', 'props' => ['title' => 'Estude', 'layout' => 'plain'], 'by_param' => ['param' => 'a', 'cases' => ['teologia' => ['title' => 'Estude teologia']]]],
            ['id' => 'barra', 'component' => 'core/text', 'props' => ['html' => '<p>b</p>'], 'style' => ['position' => 'top_bar', 'backdrop_blur' => 'medium']],
            ['id' => 'planos', 'component' => 'core/pricing', 'props' => ['items' => [['name' => 'Mensal', 'price' => 'R$ 10', 'badge' => 'Recomendado', 'highlighted' => true]]]],
            ['id' => 'falas', 'component' => 'core/testimonials', 'props' => ['items' => [['quote' => 'Bom', 'author' => 'Rui', 'rating' => 4.5]]]],
        ]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $before = Data::maps(self::entry('/a-casa'), 'blocks');
        foreach (array_column($before, 'id') as $block) {
            $url = "$at/blocos/" . Data::toStr($block);
            self::assertSame(303, $b->post($url, self::fields($b->get($url), $url), [], false)->status(), $url . ' ' . $b->text());
        }
        self::assertEquals($before, Data::maps(self::entry('/a-casa'), 'blocks'));

        $url = "$at/blocos/faixa";
        $in = self::fields($b->get($url), $url);
        $in['props'] = array_replace_recursive(Data::map($in, 'props'), ['items' => [1 => ['badge' => 'Novo']]]);
        self::assertSame(303, $b->post($url, $in, [], false)->status(), $b->text());
        self::assertSame(['Em breve', 'Novo'], array_column(Data::maps(self::entry('/a-casa'), 'blocks')[0]['props']['items'], 'badge'));
        self::assertSame(['Aquino', 'Agostinho'], array_column(Data::maps(self::entry('/a-casa'), 'blocks')[0]['props']['items'], 'title'));
    }

    public function testViewerSeesAndCannotChange(): void
    {
        $v = (new Browser(self::$site))->login('vera@example.com');
        $id = self::$casa->entries['/'];
        self::assertSame(200, $v->get("/painel/conteudo/$id")->status());
        self::assertStringNotContainsString('/ajustar', $v->body());
        self::assertSame(200, $v->get('/painel/conteudo/arquivos')->status());
        self::assertStringNotContainsString('type="file"', $v->body());
        foreach (["/painel/conteudo/$id/ajustar", "/painel/conteudo/$id/blocos/abertura", "/painel/conteudo/$id/novo-bloco?componente=core/icon", '/painel/aparencia/ajustes', '/painel/pessoas/formularios'] as $p) {
            self::assertSame(403, $v->get($p)->status(), $p);
        }
        foreach (["/painel/conteudo/$id/ajustar", "/painel/conteudo/$id/blocos/abertura", "/painel/conteudo/$id/novo-bloco", '/painel/aparencia/ajustes', '/painel/pessoas/formularios/novo', '/painel/conteudo/arquivos'] as $p) {
            self::assertSame(403, $v->get('/painel/conteudo')->post($p, [])->status(), $p);
        }
        // Rascunho pertence ao pacote dele: a tela não o põe no ar.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Rascunho']), 'changeset_id');
        $draft = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Rascunho', 'path' => '/rascunho', 'blocks' => []]), 'entry_id');
        $b = (new Browser(self::$site))->login();
        self::assertSame(200, $b->get("/painel/conteudo/$draft")->status());
        self::assertStringNotContainsString('/ajustar', $b->body());
        self::assertSame(404, $b->get("/painel/conteudo/$draft/ajustar")->status());
        self::assertSame(Headers::PANEL_CSP, $b->get('/painel/aparencia/ajustes')->header('Content-Security-Policy'));
        self::assertStringNotContainsString(' style="', $b->body());
    }

    public function testFullScreenSearchEnginesAndTabIcon(): void
    {
        $id = self::$casa->entries['/a-casa'];
        $at = "/painel/conteudo/$id/ajustar";
        $b = (new Browser(self::$site))->login();
        $in = self::fields($b->get($at), $at);
        self::assertSame(422, $b->post($at, ['canonical' => 'http://a.example/x'] + $in)->status());
        self::assertStringContainsString('Confira o endereço principal', $b->text());
        self::assertSame(422, $b->post($at, ['structured_data' => '[{"@type": '] + $in)->status());
        self::assertStringContainsString('Confira os dados estruturados', $b->text());
        self::assertStringContainsString('[{&quot;@type&quot;: ', $b->body(), 'o que a pessoa escreveu continua na tela');
        $b->post($at, ['canvas_mode' => '1', 'noindex' => '1', 'nofollow' => '1', 'canonical' => '/contato', 'structured_data' => '[{"@type": "Course", "name": "Yoga"}]', 'emit_schema_on_noindex' => '1'] + $in);
        self::assertStringContainsString('Mudança no ar', $b->text());
        self::assertStringContainsString('Tela cheia', $b->text(), 'a ficha da página diz');
        $h = self::site('/a-casa');
        foreach (['miolo--canvas', 'content="noindex, nofollow"', 'href="https://casa.example/contato/"', '"@type":"Course"'] as $x) {
            self::assertStringContainsString($x, $h);
        }
        // Salvar de novo sem mexer não perde os dados estruturados.
        $b->post($at, self::fields($b->get($at), $at));
        self::assertEquals([['@type' => 'Course', 'name' => 'Yoga']], Data::maps(self::entry('/a-casa'), 'seo.structured_data'));
        $in = self::fields($b->get($at), $at);
        $b->post($at, ['canvas_mode' => '', 'noindex' => '', 'nofollow' => '', 'canonical' => '', 'structured_data' => '', 'emit_schema_on_noindex' => ''] + $in);
        self::assertArrayNotHasKey('canvas_mode', self::entry('/a-casa'));
        self::assertSame([], array_intersect_key(Data::map(self::entry('/a-casa'), 'seo'), ['noindex' => 1, 'canonical' => 1, 'structured_data' => 1]));

        $im = imagecreatetruecolor(64, 64);
        self::assertNotFalse($im);
        ob_start();
        imagepng($im);
        $icon = self::$site->get(\AgentPress\Media\MediaLibrary::class)->add((string) ob_get_clean(), 'icone.png', 'Ícone', '', null, self::$site->actor(), true)->publicId;
        $form = '/painel/aparencia/ajustes';
        self::assertStringContainsString($icon, $b->get($form)->body());
        self::assertStringContainsString('Mudança no ar', $b->post($form, ['acao' => 'marca', 'logo' => '', 'logo_escuro' => '', 'favicon' => $icon])->text());
        self::assertStringContainsString('<link rel="apple-touch-icon"', self::site('/contato'));
        $b->post($form, ['acao' => 'marca', 'logo' => '', 'logo_escuro' => '', 'favicon' => '']);
    }
}
