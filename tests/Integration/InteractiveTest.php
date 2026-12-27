<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Mcp\Outcome;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\Color;
use PHPUnit\Framework\Attributes\DataProvider;

/** Cor de link separada, troca de esquema, blocos interativos, campanha nos links e foto de fundo: do pedido à página no ar, igual para todos no cache. */
final class InteractiveTest extends IntegrationTestCase
{
    /** Botão vivo demais para ser cor de texto em fundo claro, com um verde legível para os links. */
    private const LIGHT = ['background' => '#ffffff', 'surface' => '#f4f7f4', 'text' => '#101510', 'text_soft' => '#4a524a', 'line' => '#d5dcd5', 'primary' => '#23f91f', 'on_primary' => '#052b04', 'link' => '#0d7a12'];
    private const DARK = ['background' => '#0b120b', 'surface' => '#141d14', 'text' => '#f1f5f1', 'text_soft' => '#b5c0b5', 'line' => '#334033', 'link' => '#5ff25c'];

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Interativo', 'reason' => 'Teste.']), 'changeset_id');
    }

    /** @param array<string, mixed> $theme */
    private static function theme(array $theme): void
    {
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs] + $theme);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @param array<string, mixed> $page
     */
    private static function page(string $path, array $blocks, array $page = []): Browser
    {
        $cs = self::open();
        self::$site->ok('content_create', $page + ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página ' . $path, 'path' => $path, 'blocks' => $blocks]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return (new Browser(self::$site))->get($path);
    }

    /** A página sem as marcas que prendem o estilo de cada bloco a ele. */
    private static function html(Browser $b): string
    {
        return (string) preg_replace('/ data-k-[0-9a-f]{8}(?=[ >])/', '', $b->body());
    }

    /** @param array<string, mixed> $block */
    private static function refused(array $block): Outcome
    {
        $cs = self::open();
        $o = self::$site->call('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'X', 'path' => '/recusada', 'blocks' => [$block]]);
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        self::assertSame('invalid_blocks', Data::str($o->data, 'error.code'), Json::encode($block));

        return $o;
    }

    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    private static function image(int $r = 90, string $alt = 'Serra'): string
    {
        $im = imagecreatetruecolor(1600, 900);
        imagefill($im, 0, 0, (int) imagecolorallocate($im, $r, 120, 110));
        ob_start();
        imagepng($im);

        return self::$site->get(\AgentPress\Media\MediaLibrary::class)->add((string) ob_get_clean(), "foto$r.png", $alt, '', null, \AgentPress\Audit\Actor::system())->publicId;
    }

    public function testButtonColorNoLongerHasToBeReadableAsText(): void
    {
        $cs = self::open();
        // Sem a cor de link, vale a regra de sempre: ela é a dos botões, e um verde vivo não se lê sobre branco.
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => array_diff_key(self::LIGHT, ['link' => 1])]);
        self::assertSame('low_contrast', Data::str($o->data, 'error.code'));
        self::assertSame(['link'], array_values(array_unique(array_column(Data::maps($o->data, 'error.details.pairs'), 'color'))));
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['link' => '#23f91f'] + self::LIGHT]);
        $near = Data::str(Data::maps($o->data, 'error.details.pairs')[0], 'nearest_that_passes');
        self::assertGreaterThanOrEqual(4.5, Color::contrast($near, '#ffffff'));
        // O texto do botão continua conferido.
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['on_primary' => '#ffffff'] + self::LIGHT]);
        self::assertSame(['on_primary'], array_column(Data::maps($o->data, 'error.details.pairs'), 'color'));
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'color' => self::LIGHT]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $css = self::css(self::page('/cores', [['component' => 'core/text', 'props' => ['html' => '<p>Um <a href="/x">link</a>.</p>']]])->body());
        self::assertStringContainsString('--destaque:#23f91f', $css);
        self::assertStringContainsString('--link:#0d7a12', $css);

        // Tirar a cor de link volta à regra de antes, e por isso é recusado com este botão.
        $cs = self::open();
        self::assertSame('low_contrast', Data::str(self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['link' => null]])->data, 'error.code'));
        $t = self::$site->ok('theme_update', ['changeset_id' => $cs, 'color' => ['link' => null, 'primary' => '#0d7a12', 'on_primary' => '#ffffff']]);
        self::assertArrayNotHasKey('link', Data::map($t, 'theme.color'));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testVisitorSwitchesBetweenTwoSchemes(): void
    {
        self::theme(['color' => self::LIGHT, 'variants' => ['escuro' => ['color' => self::DARK]], 'switch' => ['between' => ['default', 'escuro'], 'start' => 'system']]);
        $light = self::image(200);
        $dark = self::image(20);
        $b = self::page('/temas', [
            ['component' => 'core/theme-toggle', 'props' => []],
            ['component' => 'core/image', 'props' => ['image' => $light, 'image_dark' => $dark]],
            ['component' => 'core/icon', 'props' => ['icon' => 'sun', 'icon_dark' => 'moon', 'alt' => 'Tema']],
            ['id' => 'caixa', 'component' => 'core/text', 'props' => ['html' => '<p>Caixa</p>'], 'style' => ['background' => 'surface']],
        ]);
        $html = self::html($b);
        self::assertStringContainsString('data-alternar-tema hidden', $html, 'sem script não há o que apertar');
        self::assertMatchesRegularExpression('#<script src="[^"]+tema[^"]*\.js[^"]*" data-claro="" data-escuro="escuro" data-inicio="system"></script>#', $html);
        self::assertLessThan(strpos($html, 'rel="stylesheet"'), strpos($html, 'data-inicio="system"'), 'a escolha vale antes de a página aparecer');
        self::assertSame(2, preg_match_all('/<img[^>]+class="[^"]*so-(claro|escuro)/', $html), 'as duas imagens estão na página, e o estilo mostra uma');
        $css = self::css($html);
        self::assertStringContainsString(':root[data-theme="escuro"]{color-scheme:dark;--fundo:#0b120b', $css);
        self::assertStringContainsString(':root[data-theme="escuro"] .e-', $css, 'o fundo próprio do bloco também troca');
        self::assertStringContainsString('public', $b->header('Cache-Control'));

        // Uma página que nasce no escuro também troca; uma em um terceiro esquema, não.
        self::theme(['variants' => ['noite' => ['color' => ['background' => '#000000', 'surface' => '#0a0a0a'] + self::DARK]]]);
        $born = self::html(self::page('/nasce-escura', [['component' => 'core/theme-toggle', 'props' => []]], ['theme_variant' => 'escuro']));
        self::assertStringContainsString('<html lang="pt-BR" data-theme="escuro">', $born);
        self::assertStringContainsString('aria-pressed="true"', $born);
        self::assertStringContainsString(':root:not([data-theme]){color-scheme:light;}', self::css($born));
        self::assertStringNotContainsString('data-alternar-tema', self::page('/terceiro', [['component' => 'core/theme-toggle', 'props' => []], ['component' => 'core/text', 'props' => ['html' => '<p>x</p>']]], ['theme_variant' => 'noite'])->body());

        $cs = self::open();
        foreach ([['between' => ['default']], ['between' => ['default', 'default']], ['between' => ['default', 'nenhum']], ['between' => ['default', 'escuro'], 'start' => 'talvez'], ['between' => ['default', 'escuro'], 'x' => 1]] as $bad) {
            self::assertContains(Data::str(self::$site->call('theme_update', ['changeset_id' => $cs, 'switch' => $bad])->data, 'error.code'), ['invalid_theme', 'invalid_arguments'], Json::encode($bad));
        }
        self::assertSame('invalid_theme', Data::str(self::$site->call('theme_update', ['changeset_id' => $cs, 'variants' => ['escuro' => null]])->data, 'error.code'), 'uma variante da troca não some sozinha');
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'switch' => null]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $html = self::html((new Browser(self::$site))->get('/temas'));
        self::assertStringNotContainsString('data-inicio', $html);
        self::assertStringNotContainsString('data-theme', $html . self::css($html), 'sem a troca, nada do outro esquema fica na página');
    }

    public function testTextsFollowAParameter(): void
    {
        $hero = ['id' => 'topo', 'component' => 'core/hero', 'props' => ['title' => 'Estude com calma', 'text' => 'Para todos', 'layout' => 'plain'], 'by_param' => ['param' => 'a', 'cases' => ['teologia' => ['title' => 'Estude teologia'], 'oracao' => ['title' => 'Reze melhor', 'text' => 'Todo dia']]]];
        $b = self::page('/variavel', [$hero]);
        $html = self::html($b);
        self::assertSame(1, substr_count($html, 'data-por="a"'));
        self::assertMatchesRegularExpression('#<h1[^>]*>Estude com calma</h1>#', $html);
        self::assertMatchesRegularExpression('#<template data-caso="teologia">((?!</template>).)*Estude teologia((?!</template>).)*Para todos#s', $html, 'o que o caso não troca vem do padrão');
        self::assertMatchesRegularExpression('#<template data-caso="oracao">((?!</template>).)*Reze melhor((?!</template>).)*Todo dia#s', $html);
        self::assertSame($html, self::html($b->get('/variavel?a=oracao')), 'a página é uma só: quem escolhe é o navegador');

        // Mexer em um caso, de dentro da mesma edição por caminho.
        $cs = self::open();
        $id = Data::str(self::$site->ok('content_get', ['path' => '/variavel']), 'entry_id');
        self::$site->ok('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => [['op' => 'set', 'block' => 'topo', 'path' => 'by_param.cases.oracao.title', 'value' => 'Reze com calma'], ['op' => 'set', 'block' => 'topo', 'path' => 'keep_campaign', 'value' => true]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $html = self::html($b->get('/variavel'));
        self::assertStringContainsString('Reze com calma', $html);
        self::assertStringContainsString('data-campanha', $html);

        $text = ['component' => 'core/text', 'props' => ['html' => '<p>Olá</p>']];
        foreach ([['param' => 'previa', 'cases' => ['x' => ['html' => '<p>a</p>']]], ['param' => 'a', 'cases' => []], ['param' => 'a', 'cases' => ['x' => ['nada' => 'a']]], ['param' => 'a b', 'cases' => ['x' => ['html' => 'a']]], ['param' => 'a', 'cases' => array_fill_keys(range(1, 13), ['html' => '<p>a</p>'])]] as $bad) {
            self::assertStringContainsString('by_param', Json::encode(self::refused(['by_param' => $bad] + $text)->data));
        }
        self::refused(['component' => 'core/group', 'props' => [], 'by_param' => ['param' => 'a', 'cases' => ['x' => []]], 'children' => [$text]]);
        self::refused(['by_param' => ['param' => 'a', 'cases' => ['x"><script>' => ['html' => '<p>a</p>']]]] + $text);
        // O HTML de um caso passa pela mesma limpeza do texto de sempre.
        $html = self::html(self::page('/caso-limpo', [['by_param' => ['param' => 'a', 'cases' => ['x' => ['html' => '<p onclick="x()">Oi<script>alert(1)</script></p>']]]] + $text]));
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('<template data-caso="x">', $html);
    }

    public function testWhatAFormLeftIsWrittenAsText(): void
    {
        $html = self::html(self::page('/confirmar', [['component' => 'core/text', 'props' => ['html' => '<p>Enviamos um link para {form:email|o seu e-mail}. <a href="/{form:email}">Ajuda</a></p>']]]));
        self::assertStringContainsString('Enviamos um link para <span data-visita="email">o seu e-mail</span>.', $html);
        self::assertStringNotContainsString('href="/<span', $html);
    }

    public function testCampaignInOutgoingLinks(): void
    {
        $settings = self::$site->get(Settings::class);
        // Quem tem settings:write muda a lista, com a mesma conferência do painel. Um cookie de sessão não sai nem assim.
        $r = self::$site->ok('settings_update', ['settings' => ['links.campaign_hosts' => 'APP.exemplo.com.br', 'links.campaign_cookies' => 'gclid=casa_gclid _fbp']]);
        self::assertSame(['links.campaign_hosts' => 'app.exemplo.com.br', 'links.campaign_cookies' => 'gclid=casa_gclid, _fbp=_fbp'], Data::map($r, 'updated'));
        $o = self::$site->call('settings_update', ['settings' => ['links.campaign_cookies' => 'x=ap_sessao']]);
        self::assertStringContainsString('links.campaign_cookies', Json::encode($o->data));
        self::$site->ok('settings_update', ['settings' => ['links.campaign_hosts' => '', 'links.campaign_cookies' => '']]);
        self::assertSame('', $settings->str('links.campaign_hosts'));
        $link = [['component' => 'core/text', 'props' => ['html' => '<p><a href="https://app.exemplo.com.br/entrar">Entrar</a></p>']]];
        self::assertStringNotContainsString('interativo', self::page('/sem-campanha', $link)->body(), 'sem uso, nenhum script a mais');

        $b = (new Browser(self::$site))->login();
        $b->get('/painel/pessoas/mensagens')->post('/painel/pessoas/integracoes', ['acao' => 'campanha', 'campaign_hosts' => 'app.exemplo.com.br', 'campaign_params' => 'oppref', 'campaign_cookies' => 'gclid=casa_gclid, _fbp']);
        $settings = self::$site->again()->get(Settings::class);
        self::assertSame(['app.exemplo.com.br', 'oppref', 'gclid=casa_gclid, _fbp=_fbp'], [$settings->str('links.campaign_hosts'), $settings->str('links.campaign_params'), $settings->str('links.campaign_cookies')]);
        $html = (new Browser(self::$site))->get('/sem-campanha')->body();
        self::assertMatchesRegularExpression('#interativo[^"]*\.js[^"]*" data-dominios="app\.exemplo\.com\.br" data-parametros="oppref" data-cookies="gclid=casa_gclid&amp;_fbp=_fbp" defer#', $html);
        self::assertStringContainsString('href="https://app.exemplo.com.br/entrar"', $html, 'o endereço só muda no navegador de quem visita');
        self::assertSame(422, $b->post('/painel/pessoas/integracoes', ['acao' => 'campanha', 'campaign_hosts' => 'app.exemplo.com.br', 'campaign_params' => '', 'campaign_cookies' => 'x=ap_sessao'])->status());
        self::assertSame(422, $b->post('/painel/pessoas/integracoes', ['acao' => 'campanha', 'campaign_hosts' => 'não é domínio', 'campaign_params' => '', 'campaign_cookies' => ''])->status());
        self::assertSame('app.exemplo.com.br', self::$site->again()->get(Settings::class)->str('links.campaign_hosts'));
        $b->post('/painel/pessoas/integracoes', ['acao' => 'campanha', 'campaign_hosts' => '', 'campaign_params' => '', 'campaign_cookies' => '']);

        $html = self::html(self::page('/com-campanha', [['keep_campaign' => true] + $link[0], $link[0]]));
        self::assertSame(1, substr_count($html, ' data-campanha'), 'só o bloco que pediu');
        self::assertStringContainsString('data-dominios="" data-parametros=""', $html);
    }

    public function testSidebarDialogMarqueeAndChat(): void
    {
        $text = static fn (string $t): array => ['component' => 'core/text', 'props' => ['html' => "<p>$t</p>"]];
        $html = self::html(self::page('/aplicativo', [
            ['id' => 'app', 'component' => 'core/layout', 'props' => ['arrangement' => 'sidebar-left', 'sidebar' => 'app', 'collapsible' => 'icons', 'phone_sidebar' => 'drawer', 'drawer_button' => 'Conversas', 'height' => 'screen'], 'children' => [['component' => 'core/nav', 'props' => ['label' => 'Menu', 'items' => [['label' => 'Criar conta', 'href' => '#cadastro', 'icon' => 'user']]]], $text('Conteúdo')]],
            ['id' => 'cadastro', 'component' => 'core/dialog', 'props' => ['title' => 'Crie sua conta', 'kind' => 'drawer-right'], 'children' => [$text('Dentro da janela')]],
            ['component' => 'core/cards', 'props' => ['layout' => 'marquee', 'items' => [['title' => 'Aquino', 'badge' => 'Em breve'], ['title' => 'Agostinho']]]],
            ['component' => 'core/chat-demo', 'props' => ['label' => 'Sua pergunta', 'answer' => '<p>Boa pergunta.<script>alert(1)</script></p>', 'action' => ['label' => 'Criar conta', 'href' => '#cadastro'], 'question_param' => 'q', 'invite_title' => 'Continue', 'suggestions' => ['O que é a graça?']]],
            $text('Chamada') + ['style' => ['position' => 'floating', 'corner' => 'bottom_bar', 'appear' => 'after_first', 'hide_on' => ['tablet', 'desktop']]],
        ], ['hide_header' => true, 'hide_footer' => true]));
        self::assertMatchesRegularExpression('#<button class="recolher"[^>]+aria-expanded="true" data-recolher hidden>#', $html);
        self::assertStringContainsString('recolhe-icons altura-screen" data-lateral>', $html);
        self::assertStringContainsString('<span>Conversas</span></button>', $html);
        self::assertMatchesRegularExpression('#<dialog class="janela janela-drawer-right janela-medium" aria-labelledby="cadastro-t">.*Dentro da janela.*</dialog>#s', $html);
        self::assertSame(2, substr_count($html, '<h3>Aquino</h3>') / 4, 'duas faixas iguais, com o bastante para encher a tela');
        self::assertMatchesRegularExpression('#<ul class="cartoes[^"]*" aria-hidden="true" inert>#', $html, 'a segunda não é lida nem recebe foco');
        self::assertStringContainsString('class="parar"><input type="checkbox">', $html, 'dá para parar sem o mouse');
        self::assertStringContainsString('<p class="selo">Em breve</p>', $html);
        self::assertStringContainsString('data-conversa="q"', $html);
        self::assertStringNotContainsString('alert(1)', $html);
        self::assertStringContainsString('<h2>Continue</h2>', $html, 'sem título no bloco, o convite não pula um nível');
        self::assertStringContainsString(' data-aparece', $html);
        self::assertStringNotContainsString('style=', $html);
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*(\bsrc=|ld\+json))/', $html, 'nenhum script escrito dentro da página');
        self::refused(['component' => 'core/dialog', 'props' => ['title' => 'x'], 'style' => ['position' => 'floating'], 'children' => [$text('a')]]);
        self::refused($text('a') + ['style' => ['appear' => 'after_first']]);
    }

    public function testPhotoBehindATextAndAForm(): void
    {
        $photo = self::image(120);
        $cs = self::open();
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'lista', 'name' => 'Lista', 'fields' => [['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $hero = ['id' => 'topo', 'component' => 'core/layout', 'props' => ['arrangement' => '1-1'], 'children' => [['component' => 'core/hero', 'props' => ['title' => 'Comece hoje', 'layout' => 'plain']], ['component' => 'core/form', 'props' => ['form' => 'lista']]],
            'style' => ['width' => 'full', 'min_height' => 'screen', 'background_image' => ['media' => $photo, 'overlay' => ['color' => ['from' => '#052b04', 'to' => '#000000', 'angle' => 90], 'opacity' => 75], 'position' => 'top']]];
        $html = self::html(self::page('/capa', [$hero]));
        $css = self::css($html);
        self::assertMatchesRegularExpression('#background:linear-gradient\(90deg,rgb\(5 43 4 / 0\.75\),rgb\(0 0 0 / 0\.75\)\),url\("/media/[^"]+"\) top/cover no-repeat,\#052b04;#', $css);
        self::assertStringContainsString('min-height:calc(100vh', $css);
        self::assertStringNotContainsString('style=', $html);

        $with = static fn (array $image, string $component = 'core/group'): array => ['component' => $component, 'props' => [], 'style' => ['background_image' => $image]] + ($component === 'core/group' ? ['children' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']]]] : ['props' => ['html' => '<p>a</p>']]);
        self::refused($with(['media' => 'nao-existe']));
        self::refused($with(['media' => $photo, 'overlay' => ['opacity' => 5]]));
        self::refused($with(['media' => $photo], 'core/text'));
    }

    public function testBadgeAndStars(): void
    {
        $html = self::html(self::page('/planos', [
            ['component' => 'core/pricing', 'props' => ['items' => [['name' => 'Mensal', 'price' => 'R$ 10', 'badge' => 'Recomendado', 'highlighted' => true], ['name' => 'Anual', 'price' => 'R$ 90']]]],
            ['component' => 'core/testimonials', 'props' => ['items' => [['quote' => 'Ótimo.', 'author' => 'Bia', 'rating' => 4.5], ['quote' => 'Bom.', 'author' => 'Rui']]]],
        ]));
        self::assertSame(1, substr_count($html, '<p class="selo">Recomendado</p>'));
        self::assertSame(1, substr_count($html, 'class="estrelas estrelas-9"'));
        self::assertMatchesRegularExpression('#<span class="so-leitor">[^<]*4,5[^<]*5[^<]*</span>#', $html);
        self::refused(['component' => 'core/testimonials', 'props' => ['items' => [['quote' => 'a', 'author' => 'b', 'rating' => 6]]]]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function before(): iterable
    {
        yield 'cartões' => [['component' => 'core/cards', 'props' => ['items' => [['title' => 'Um']]]], 'faixa'];
        yield 'layout' => [['component' => 'core/layout', 'props' => ['arrangement' => 'sidebar-left'], 'children' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']], ['component' => 'core/text', 'props' => ['html' => '<p>b</p>']]]], '<dialog'];
        yield 'depoimentos' => [['component' => 'core/testimonials', 'props' => ['items' => [['quote' => 'a', 'author' => 'b']]]], 'estrelas'];
        yield 'planos' => [['component' => 'core/pricing', 'props' => ['items' => [['name' => 'a', 'price' => '1']]]], 'selo'];
    }

    /** @param array<string, mixed> $block */
    #[DataProvider('before')]
    public function testBlocksFromBeforeStayTheSame(array $block, string $new): void
    {
        $html = self::html(self::page('/antes-' . substr(hash('sha256', $new), 0, 6), [$block]));
        self::assertStringNotContainsString($new, $html);
        self::assertStringNotContainsString('interativo', $html);
        self::assertStringNotContainsString('data-lateral', $html);
    }
}
