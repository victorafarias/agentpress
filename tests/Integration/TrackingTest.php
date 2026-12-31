<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Settings\CampaignLinks;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tracking\Tracking;
use PHPUnit\Framework\Attributes\DataProvider;

/** Serviços de fora entram por configuração: sem script na página, só com o aceite, só onde foram pedidos e com os endereços deles. */
final class TrackingTest extends IntegrationTestCase
{
    private const ADS = ['id' => 'anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-123456789'], 'events' => [['name' => 'conversion', 'routes' => ['/obrigado*'], 'params' => ['send_to' => 'AW-123456789/abc', 'value' => 10.5]]]];

    private const GTM = ['id' => 'conteiner', 'provider' => 'google_tag_manager', 'config' => ['container_id' => 'GTM-ABC1234', 'services' => ['google_tag', 'meta_pixel'], 'others' => [['name' => 'LinkedIn', 'category' => 'marketing', 'origins' => ['script' => ['https://snap.licdn.com'], 'image' => ['https://px.ads.linkedin.com']], 'cookies' => [['name' => 'li_fat_id', 'purpose' => 'Liga a visita ao anúncio.', 'days' => 30]]]]], 'events' => [['name' => 'comprou', 'routes' => ['/obrigado*'], 'params' => ['valor' => 10]]]];

    protected function tearDown(): void
    {
        self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [], 'links.campaign_cookie_domain' => '', 'links.campaign_cookies' => '', 'links.campaign_params' => '', 'consent.enabled' => true]]);
        parent::tearDown();
    }

    /** @param list<array<string, mixed>> $items */
    private static function save(array $items): void
    {
        self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => $items]]);
    }

    /** @return list<array<string, mixed>> o que a página entrega ao navegador */
    private static function data(string $html): array
    {
        return preg_match('#<script type="application/json" data-ap-tracking>(.*?)</script>#s', $html, $m) === 1 ? Data::maps(['x' => json_decode($m[1], true)], 'x') : [];
    }

    private static function page(string $path): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Página']), 'changeset_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página ' . $path, 'path' => $path, 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    public function testAServiceLoadsOnlyWithConsentAndOnItsPages(): void
    {
        self::page('/obrigado-pela-compra');
        self::page('/precos');
        $b = new Browser(self::$site);
        self::assertStringNotContainsString('data-ap-tracking', $b->get('/precos')->body(), 'sem serviço, a página não muda');
        $plain = $b->header('Content-Security-Policy');

        self::save([self::ADS]);
        $html = $b->get('/precos')->body();
        self::assertEquals([['id' => 'anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-123456789'], 'events' => []]], self::data($html));
        self::assertMatchesRegularExpression('#<template data-script="/assets/rastreio-google\.js\?v=[^"]+" data-categoria="marketing" data-item="anuncios"></template>#', $html, 'quem o liga é o aceite, no navegador');
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*(\bsrc=|json))/', $html, 'nada escrito dentro da página roda');
        self::assertStringNotContainsString('src="https://www.googletagmanager', $html);
        $csp = $b->header('Content-Security-Policy');
        foreach (['script-src' => 'https://www.googletagmanager.com', 'connect-src' => 'https://googleads.g.doubleclick.net', 'frame-src' => 'https://td.doubleclick.net'] as $directive => $origin) {
            self::assertMatchesRegularExpression("#$directive [^;]*" . preg_quote($origin, '#') . '#', $csp);
        }
        self::assertStringNotContainsString('unsafe', $csp);
        self::assertStringContainsString("default-src 'none'", $csp);

        $events = Data::maps(self::data($b->get('/obrigado-pela-compra')->body())[0], 'events');
        self::assertEquals([['on' => 'pageview', 'name' => 'conversion', 'params' => ['send_to' => 'AW-123456789/abc', 'value' => 10.5]]], $events, 'a conversão só na página dela');

        // Só nas páginas pedidas, e a política de conteúdo das outras não muda.
        self::save([['routes' => ['/obrigado*']] + self::ADS]);
        self::assertSame([], self::data($b->get('/precos')->body()));
        self::assertSame($plain, $b->header('Content-Security-Policy'));
        self::assertCount(1, self::data($b->get('/obrigado-pela-compra')->body()));

        // Domínio de outra cópia do site: nada dispara nesta.
        self::save([['hosts' => ['producao.example']] + self::ADS]);
        self::assertSame([], self::data($b->get('/precos')->body()));
        self::save([['hosts' => ['*.casa.example', 'casa.example']] + self::ADS]);
        self::assertCount(1, self::data($b->get('/precos')->body()));
        self::save([['enabled' => false] + self::ADS]);
        self::assertSame([], self::data($b->get('/precos')->body()));
    }

    public function testAContainerOnlyOpensThePageToWhatWasDeclared(): void
    {
        self::page('/obrigado-conteiner');
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [self::GTM]]]);
        self::assertArrayNotHasKey('warnings', $r);
        $b = new Browser(self::$site);
        $html = $b->get('/obrigado-conteiner')->body();
        self::assertEquals([['id' => 'conteiner', 'provider' => 'google_tag_manager', 'config' => ['container_id' => 'GTM-ABC1234'], 'events' => [['on' => 'pageview', 'name' => 'comprou', 'params' => ['valor' => 10]]]]], self::data($html), 'a página não precisa saber o resto');
        self::assertMatchesRegularExpression('#<template data-script="/assets/rastreio-gtm\.js\?v=[^"]+" data-categoria="estatisticas marketing" data-item="conteiner"></template>#', $html, 'traz medição e anúncio: pede os dois aceites');
        $csp = $b->header('Content-Security-Policy');
        $script = preg_match('#script-src ([^;]+)#', $csp, $m) === 1 ? explode(' ', $m[1]) : [];
        self::assertSame(['https://www.googletagmanager.com', 'https://connect.facebook.net', 'https://snap.licdn.com'], array_values(array_filter($script, static fn (string $o): bool => str_starts_with($o, 'https://') && !str_contains($o, 'casa.example'))));
        self::assertStringContainsString('https://px.ads.linkedin.com', $csp);
        self::assertStringNotContainsString('tiktok', $csp, 'o que não foi declarado continua fora, mesmo que alguém o ponha no contêiner');
        self::assertStringNotContainsString('unsafe', $csp);
        self::assertStringContainsString("default-src 'none'", $csp);

        $text = $b->text();
        self::assertStringContainsString('Parte dos dados vai para Google.', $text);
        self::assertStringContainsString('ferramentas de anúncio de Google, LinkedIn, Meta', $text);
        self::assertSame(['_ga', '_ga_*', '_fbp', '_fbc', 'li_fat_id'], array_column(Data::maps(self::$site->ok('settings_get', ['prefix' => 'privacy.']), 'tracking_cookies'), 'name'));

        // O que settings_get devolve pode voltar inteiro, com a categoria que o sistema escolheu.
        $saved = Data::maps(Data::map(self::$site->ok('settings_get', ['prefix' => 'integrations.']), 'settings'), 'integrations.tracking');
        self::assertSame('marketing', Data::str($saved[0], 'category'));
        self::save($saved);

        // Uma empresa a mais dentro do contêiner pergunta de novo a todos.
        $version = static fn (): string => self::$site->again()->get(Settings::class)->str('consent.version');
        $before = $version();
        $more = self::GTM;
        $more['config']['services'][] = 'tiktok_pixel';
        self::save([$more]);
        self::assertNotSame($before, $version());

        self::save([['config' => ['container_id' => 'GTM-ABC1234', 'services' => ['google_tag']]] + self::GTM]);
        self::assertStringContainsString('data-categoria="estatisticas" data-item="conteiner"', $b->get('/')->body());
    }

    public function testTheSameServiceInsideAndOutsideTheContainerIsPointedOut(): void
    {
        $both = [self::GTM, ['id' => 'meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '123456789012345']]];
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => $both]]);
        self::assertStringContainsString('counts twice', implode(' ', Data::strings($r, 'warnings')));
        self::assertStringContainsString('cada visita conta em dobro', (new Browser(self::$site))->login()->get('/painel/pessoas/cookies')->text());
        $apart = $both;
        $apart[1]['routes'] = ['/curso*'];
        $apart[0]['routes'] = ['/loja*', '/'];
        self::assertArrayNotHasKey('warnings', self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => $apart]]), 'em páginas diferentes não se somam');
        $both[1]['enabled'] = false;
        self::assertArrayNotHasKey('warnings', self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => $both]]));
    }

    public function testThePanelTurnsOnAContainer(): void
    {
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        $in = ['antes' => '', 'id' => 'conteiner', 'provider' => 'google_tag_manager', 'account' => 'GTM-ABC1234', 'category' => 'statistics', 'hosts' => '', 'routes' => '/*', 'events' => '', 'options' => '', 'enabled' => '1', 'acao' => 'salvar'];
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', $in)->status());
        self::assertStringContainsString('Marque o que existe dentro do contêiner', $b->text());
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['account' => 'G-ABC1234567', 'dentro_google_ads' => '1'] + $in)->status());
        self::assertStringContainsString('Ele começa com GTM-', $b->text());
        self::assertMatchesRegularExpression('#name="dentro_google_ads"[^>]* checked#', $b->body(), 'o que a pessoa marcou continua na tela');
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['options' => '{"others": [{"name": "X"}]}'] + $in)->status());
        self::assertStringContainsString('Confira as outras empresas do contêiner', $b->text());
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['provider' => 'google_tag'] + $in)->status());
        self::assertStringContainsString('escolha o serviço Contêiner do Google Tag Manager', $b->text());

        $others = '{"others": [{"name": "LinkedIn", "origins": {"script": ["https://snap.licdn.com"]}}]}';
        self::assertSame(200, $b->post('/painel/pessoas/cookies/servicos', ['dentro_google_tag' => '1', 'dentro_google_ads' => '1', 'options' => $others] + $in)->status(), $b->text());
        $saved = Data::maps(['x' => self::$site->again()->get(Settings::class)->get('integrations.tracking')], 'x')[0];
        self::assertSame(['google_tag', 'google_ads'], Data::strings($saved, 'config.services'));
        self::assertSame('marketing', Data::str($saved, 'config.others.0.category'), 'sem dizer, vale a mais cuidadosa');
        self::assertStringContainsString('Google, Google Ads, LinkedIn', $b->get('/painel/pessoas/cookies')->text());
        self::assertStringContainsString('Estatísticas + Marketing', $b->text());
        $edit = $b->get('/painel/pessoas/cookies?servico=conteiner')->body();
        self::assertStringContainsString('value="GTM-ABC1234"', $edit);
        self::assertMatchesRegularExpression('#name="dentro_google_ads"[^>]* checked#', $edit);
        self::assertDoesNotMatchRegularExpression('#name="dentro_meta_pixel"[^>]* checked#', $edit);
        self::assertStringContainsString('snap.licdn.com', $edit);
        self::assertStringNotContainsString('&quot;services&quot;', $edit, 'as caixas já dizem isso');
    }

    public function testSystemPagesAndPreviewsNeverLoadIt(): void
    {
        self::save([self::ADS]);
        $b = new Browser(self::$site);
        self::assertSame([], self::data($b->get('/_ap/membro/entrar')->body()), 'telas do sistema podem ter um segredo no endereço');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Prévia']), 'changeset_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Rascunho', 'path' => '/rascunho', 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>a</p>']]]]);
        self::assertSame([], self::data($b->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/rascunho']), 'url'))->body()));
    }

    public function testAPageWithAPasswordFieldNeedsTheOwnersYes(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Cadastro']), 'changeset_id');
        self::$site->get(Settings::class)->set('forms.remote_hosts', 'api.casa.invalid');
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'cadastro', 'name' => 'Criar conta', 'store_submissions' => false, 'remote_action' => ['url' => 'https://api.casa.invalid/c'], 'fields' => [['name' => 'email', 'label' => 'E-mail', 'type' => 'email'], ['name' => 'senha', 'label' => 'Senha', 'type' => 'password']]]);
        $page = self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Criar conta', 'path' => '/criar-conta', 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'cadastro']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = new Browser(self::$site);
        $r = self::$site->ok('tracking_save', self::ADS);
        self::assertStringContainsString('"anuncios" does not load on /criar-conta', implode(' ', Data::strings($r, 'warnings')));
        self::assertSame([], self::data($b->get('/criar-conta')->body()));
        self::assertStringNotContainsString('googletagmanager', $b->header('Content-Security-Policy'), 'nem o endereço é liberado');
        self::assertNotSame([], self::data($b->get('/')->body()), 'nas outras páginas nada muda');
        $panel = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        self::assertStringContainsString('O serviço anuncios não carrega em /criar-conta', $panel->text());

        $in = ['antes' => 'anuncios', 'id' => 'anuncios', 'provider' => 'google_ads', 'account' => 'AW-123456789', 'category' => '', 'hosts' => '', 'routes' => '/*', 'events' => '', 'options' => '', 'enabled' => '1', 'password_pages' => '1', 'acao' => 'salvar'];
        self::assertSame(200, $panel->post('/painel/pessoas/cookies/servicos', $in)->status());
        self::assertStringNotContainsString('não carrega em', $panel->text());
        self::assertMatchesRegularExpression('/name="password_pages"[^>]* checked/', $panel->get('/painel/pessoas/cookies?servico=anuncios')->body());
        self::assertSame(['anuncios'], array_column(self::data($b->get('/criar-conta')->body()), 'id'));
        self::assertArrayNotHasKey('warnings', self::$site->ok('tracking_save', ['id' => 'anuncios', 'events' => []]));
        self::assertStringNotContainsString('password_pages', $b->get('/criar-conta')->body(), 'a permissão é do site, não da página');
        self::$site->ok('tracking_save', ['id' => 'anuncios', 'password_pages' => false, 'routes' => ['/obrigado*']]);
        self::assertArrayNotHasKey('warnings', self::$site->ok('tracking_save', ['id' => 'anuncios', 'enabled' => true]), 'quem só vale em outra página não perde nada');
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Sem cadastro']), 'changeset_id');
        self::$site->ok('content_trash', ['changeset_id' => $cs, 'entry_id' => $page['entry_id']]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertArrayNotHasKey('warnings', self::$site->ok('tracking_save', ['id' => 'anuncios', 'routes' => ['/*']]), 'sem a página, o aviso some');
    }

    public function testOneServiceChangesWithoutTouchingTheOthers(): void
    {
        $r = self::$site->ok('tracking_save', self::ADS);
        self::assertSame(['anuncios'], $r['services']);
        self::assertSame('marketing', Data::str($r, 'service.category'));
        self::assertStringContainsString('asked again', Data::str($r, 'notice'));

        // Outra pessoa liga um serviço enquanto este processo ainda tem a lista de antes na memória.
        self::$site->get(Settings::class)->get('integrations.tracking');
        self::$site->again()->ok('tracking_save', ['id' => 'meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '123456789012345'], 'events' => [['name' => 'Lead', 'routes' => ['/obrigado*']]]]);
        $r = self::$site->ok('tracking_save', ['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-ABC1234567']]);
        self::assertSame(['anuncios', 'meta', 'visitas'], $r['services']);

        $r = self::$site->ok('tracking_save', ['id' => 'meta', 'enabled' => false]);
        self::assertSame([false, '123456789012345', 'Lead'], [Data::bool($r, 'service.enabled'), Data::str($r, 'service.config.pixel_id'), Data::str($r, 'service.events.0.name')], 'o que não veio fica como estava');
        self::assertArrayNotHasKey('notice', $r);
        $r = self::$site->ok('tracking_save', ['id' => 'visitas', 'provider' => 'google_tag_manager', 'config' => ['container_id' => 'GTM-ABC1234', 'services' => ['google_ads']]]);
        self::assertSame(['container_id' => 'GTM-ABC1234', 'services' => ['google_ads'], 'others' => []], Data::map($r, 'service.config'));
        self::assertSame('statistics', Data::str(self::$site->ok('tracking_save', ['id' => 'visitas', 'config' => ['container_id' => 'GTM-ABC1234', 'services' => ['google_tag']]]), 'service.category'), 'a do contêiner acompanha o que ele traz');

        $o = self::$site->call('tracking_save', ['id' => 'meta', 'config' => ['pixel_id' => 'x']])->data;
        self::assertSame('invalid_settings', Data::str($o, 'error.code'));
        self::assertSame('missing_scope', Data::str(self::$site->call('tracking_save', self::ADS, self::$site->agent('Leitor', ['content:read']))->data, 'error.code'));
        $o = self::$site->call('tracking_save', ['id' => 'nada', 'remove' => true])->data;
        self::assertSame(['tracking_not_found', ['anuncios', 'meta', 'visitas']], [Data::str($o, 'error.code'), Data::strings($o, 'error.details.available')]);
        $r = self::$site->ok('tracking_save', ['id' => 'anuncios', 'remove' => true]);
        self::assertSame([true, ['meta', 'visitas']], [$r['removed'], $r['services']]);
        self::assertGreaterThan(0, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE action = 'tool.tracking_save' AND outcome = 'ok'"));
    }

    public function testAnEventThatCanNeverCountIsPointedOut(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Alvos']), 'changeset_id');
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'contato', 'name' => 'Contato', 'fields' => [['name' => 'nome', 'label' => 'Nome', 'type' => 'text']]]);
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/chamada', 'label' => 'Chamada', 'description' => 'Uma chamada.', 'schema' => ['type' => 'object', 'properties' => new \stdClass()], 'template' => '<p id="oferta"><a href="/precos" data-cta="topo">Ver</a></p>', 'example' => new \stdClass()]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Alvos', 'path' => '/alvos', 'blocks' => [['id' => 'planos', 'component' => 'core/text', 'props' => ['html' => '<p><a href="/precos">Ver</a></p>']], ['component' => 'site/chamada', 'props' => new \stdClass()]]]);
        $click = static fn (string $s): array => ['events' => [['on' => 'click', 'selector' => $s, 'name' => 'a']]] + self::ADS;
        $said = static fn (array $item): string => implode(' ', Data::strings(self::$site->ok('tracking_save', $item), 'warnings'));
        self::assertStringContainsString('a click on #planos', $said($click('#planos a')), 'o que ainda não foi publicado não conta');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        foreach (['#planos a', '#oferta a', '[data-cta]', '#conteudo a', 'a[href="#nada"], a[href^="tel:"]', '#planos a, [data-cta="topo"]'] as $s) {
            self::assertSame('', $said($click($s)), $s);
        }
        self::assertStringContainsString('a click on #plano,', $said($click('#planos a, #plano a')));
        self::assertStringContainsString('core/text drops data-* attributes', $said($click('[data-plano]')));
        self::assertSame('', $said(['events' => [['on' => 'form_submit', 'form' => 'contato', 'name' => 'Lead'], ['on' => 'form_submit', 'name' => 'Lead']]] + self::ADS));
        self::assertStringContainsString('waits for the form "contacto"', $said(['events' => [['on' => 'form_submit', 'form' => 'contacto', 'name' => 'Lead']]] + self::ADS));
    }

    public function testAServiceSavedBeforeARuleKeepsWorkingAndIsPointedOut(): void
    {
        $old = ['id' => 'velho', 'provider' => 'custom', 'enabled' => true, 'category' => 'marketing', 'hosts' => ['casa.example'], 'routes' => ['/*'], 'config' => ['name' => 'Google', 'script_url' => 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', 'attributes' => [], 'data' => [], 'origins' => [], 'cookies' => []], 'events' => []];
        self::$site->get(Settings::class)->set('integrations.tracking', [$old]);
        $r = self::$site->ok('tracking_save', self::ADS);
        self::assertSame(['velho', 'anuncios'], $r['services']);
        self::assertStringContainsString('"velho" was saved before a rule changed', implode(' ', Data::strings($r, 'warnings')));
        self::assertSame('invalid_settings', Data::str(self::$site->call('tracking_save', ['id' => 'velho', 'enabled' => false])->data, 'error.code'));
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        self::assertStringContainsString('O serviço velho continua como estava', $b->text());
        $b->post('/painel/pessoas/cookies/servicos', ['antes' => '', 'id' => 'outro', 'provider' => 'google_ads', 'account' => 'https://www.googletagmanager.com/gtm.js?id=GTM-1', 'enabled' => '1', 'acao' => 'salvar']);
        self::assertSame(422, $b->status());
        $b->post('/painel/pessoas/cookies/servicos', ['antes' => '', 'id' => 'outro', 'provider' => 'custom', 'name' => 'Google', 'script_url' => 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', 'enabled' => '1', 'acao' => 'salvar']);
        self::assertStringContainsString('escolha o serviço Contêiner do Google Tag Manager', $b->text());
    }

    /** Aconteceu em um site de verdade: os eventos saíam da página, e só as visitas chegavam ao Google Analytics. */
    public function testEventsSentToTheNameOfTheTagAreNotLostInSilence(): void
    {
        $event = ['on' => 'custom', 'routes' => ['/*'], 'name' => 'begin_signup', 'params' => ['method' => 'email']];
        $old = ['id' => 'visitas', 'provider' => 'google_tag', 'enabled' => true, 'category' => 'statistics', 'hosts' => ['casa.example'], 'routes' => ['/*'], 'config' => ['measurement_id' => 'GT-ABC1234'], 'events' => [$event, $event]];
        self::$site->get(Settings::class)->set('integrations.tracking', [$old]);
        $lost = static fn (): array => array_column(Data::maps(self::$site->ok('site_diagnose'), 'content'), 'items', 'problem')['tracking_events_that_never_arrive'] ?? [];
        self::assertSame([['service' => 'visitas', 'events' => ['begin_signup']]], $lost());
        self::assertSame([], self::$site->get(Tracking::class)->receiving('begin_signup'));
        $r = self::$site->ok('tracking_save', self::ADS);
        self::assertStringContainsString('"visitas" was saved before a rule changed and stays as it was, but it cannot be saved like this again: config.measurement_id: GT-', implode(' ', Data::strings($r, 'warnings')));

        $o = self::$site->call('tracking_save', ['id' => 'visitas', 'routes' => ['/oferta*']])->data;
        self::assertStringContainsString('starts with G-', Data::str($o, 'error.details.problems.0.problem'));
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        self::assertStringContainsString('O serviço visitas continua como estava', $b->text());
        $b->post('/painel/pessoas/cookies/servicos', ['antes' => 'visitas', 'id' => 'visitas', 'provider' => 'google_tag', 'account' => 'GT-ABC1234', 'events' => Json::encode([$event]), 'enabled' => '1', 'acao' => 'salvar']);
        self::assertSame(422, $b->status());
        self::assertStringContainsString('Se começa com GT-, ele não recebe eventos', $b->text());

        $r = self::$site->ok('tracking_save', ['id' => 'visitas', 'config' => ['measurement_id' => 'G-ABC1234567']]);
        self::assertStringNotContainsString('was saved before a rule changed', implode(' ', Data::strings($r, 'warnings')));
        self::assertSame([[], ['visitas']], [$lost(), self::$site->again()->get(Tracking::class)->receiving('begin_signup')]);
    }

    public function testPersonalDataIsNotACampaign(): void
    {
        $item = ['events' => [['name' => 'a', 'params' => ['x' => '{query:email}']]]] + self::ADS;
        $o = self::$site->call('settings_update', ['settings' => ['integrations.tracking' => [$item], 'links.campaign_params' => 'oppref, email']])->data;
        self::assertSame(['links.campaign_params', 'integrations.tracking.0.events.0.params'], array_reverse(array_column(Data::maps($o, 'error.details.problems'), 'field')));
        $b = (new Browser(self::$site))->login();
        $in = ['acao' => 'campanha', 'campaign_hosts' => 'app.example.com', 'campaign_cookies' => '', 'campaign_cookie_domain' => ''];
        $b->get('/painel/pessoas/mensagens');
        self::assertSame(422, $b->post('/painel/pessoas/integracoes', ['campaign_params' => 'oppref, email'] + $in)->status());
        self::assertStringContainsString('não pode ser de um dado pessoal', $b->text());

        // Quem já leva o e-mail para o próprio aplicativo pelos links continua levando, mas nunca para um serviço.
        self::$site->get(Settings::class)->set('links.campaign_params', 'email');
        self::assertSame(200, $b->post('/painel/pessoas/integracoes', ['campaign_params' => 'email, oppref'] + $in)->status(), $b->text());
        self::assertSame('email, oppref', self::$site->again()->get(Settings::class)->str('links.campaign_params'));
        self::assertSame('invalid_settings', Data::str(self::$site->call('tracking_save', $item)->data, 'error.code'));
        self::$site->ok('settings_update', ['settings' => ['links.campaign_hosts' => '']]);
    }

    public function testValuesCannotLeaveTheirPlace(): void
    {
        self::save([['provider' => 'custom', 'id' => 'proprio', 'config' => ['name' => 'Empresa </script><script>alert(1)</script>', 'script_url' => 'https://medidor.example.com/a.js?x=1&y=2', 'attributes' => ['data-chave' => '"><img src=x>'], 'data' => ['texto' => '</script><!--'], 'origins' => ['connect' => ['https://api.example.com']], 'cookies' => [['name' => '_med', 'purpose' => 'Conta visitas.', 'days' => 30]]]]]);
        $b = (new Browser(self::$site))->get('/');
        self::assertStringNotContainsString('<script>alert', $b->body());
        self::assertStringNotContainsString('<!--', $b->body());
        self::assertSame('</script><!--', Data::str(self::data($b->body())[0], 'config.data.texto'));
        self::assertStringContainsString('connect-src \'self\' https://medidor.example.com https://api.example.com', $b->header('Content-Security-Policy'));
        $r = self::$site->ok('settings_get', ['prefix' => 'integrations.']);
        self::assertSame(['_med', 'Conta visitas.', 30], [Data::str($r, 'tracking_cookies.0.name'), Data::str($r, 'tracking_cookies.0.purpose'), Data::int($r, 'tracking_cookies.0.days')]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function wrong(): iterable
    {
        yield 'sem nome' => [['id' => ''] + self::ADS, 'id'];
        yield 'serviço que não existe' => [['provider' => 'outro'] + self::ADS, 'provider'];
        yield 'anúncio como estatística' => [['category' => 'statistics'] + self::ADS, 'category'];
        yield 'anúncio como necessário' => [['category' => 'necessary'] + self::ADS, 'category'];
        yield 'conta de anúncio na tag, como estatística' => [['provider' => 'google_tag', 'category' => 'statistics'] + self::ADS, 'category'];
        yield 'número de outra coisa' => [['config' => ['measurement_id' => 'UA-1']] + self::ADS, 'config.measurement_id'];
        yield 'contêiner GTM' => [['config' => ['measurement_id' => 'GTM-ABC123']] + self::ADS, 'config.measurement_id'];
        $gtm = static fn (array $config): array => ['config' => $config + ['container_id' => 'GTM-ABC1234', 'services' => ['google_tag']]] + self::GTM;
        $other = static fn (array $o): array => $gtm(['others' => [$o + ['name' => 'X', 'origins' => ['script' => ['https://a.example.com']]]]]);
        yield 'contêiner sem dizer o que tem' => [$gtm(['services' => []]), 'config.services'];
        yield 'contêiner com serviço que não existe' => [$gtm(['services' => ['linkedin']]), 'config.services'];
        yield 'contêiner com número de conta' => [$gtm(['container_id' => 'G-ABC1234567']), 'config.container_id'];
        yield 'contêiner com anúncio como estatística' => [['category' => 'statistics'] + self::GTM, 'category'];
        yield 'contêiner com endereços soltos' => [$gtm(['origins' => ['script' => ['https://a.example.com']]]), 'config.origins'];
        yield 'empresa do contêiner sem nome' => [$other(['name' => '']), 'config.others.0.name'];
        yield 'empresa do contêiner sem endereço' => [$other(['origins' => []]), 'config.others.0.origins'];
        yield 'empresa do contêiner em categoria que não existe' => [$other(['category' => 'necessary']), 'config.others.0.category'];
        foreach (["'unsafe-inline'", "'unsafe-eval'", 'https://*', 'http://a.example.com', 'https://a.example.com/x', 'https://a.example.com; script-src *', 'data:', 'https://*.com.br', 'https://*.github.io', 'https://*.amazonaws.com', 'https://*.s3.amazonaws.com', 'https://cdn.jsdelivr.net', 'https://*.jsdelivr.net', 'https://unpkg.com', 'https://storage.googleapis.com', 'https://s3.sa-east-1.amazonaws.com', 'https://casa.example', 'https://*.casa.example'] as $o) {
            yield 'contêiner com script de ' . $o => [$other(['origins' => ['script' => [$o]]]), 'config.others.0.origins.script'];
        }
        yield 'contêiner que manda a qualquer nuvem' => [$other(['origins' => ['connect' => ['https://*.cloudfront.net']]]), 'config.others.0.origins.connect'];
        yield 'evento que mexe no bloqueio' => [['events' => [['name' => 'a', 'params' => ['gtm.blocklist' => []]]]] + self::GTM, 'events.0.params'];
        yield 'evento que mexe no bloqueio por dentro' => [['events' => [['name' => 'a', 'params' => ['gtm' => ['blocklist' => []]]]]] + self::GTM, 'events.0.params'];
        yield 'evento do próprio Tag Manager' => [['events' => [['name' => 'gtm.js']]] + self::GTM, 'events.0.name'];
        yield 'campo a mais' => [['script' => 'alert(1)'] + self::ADS, 'script'];
        yield 'config a mais' => [['config' => ['measurement_id' => 'AW-123456789', 'inline' => 'x']] + self::ADS, 'config.inline'];
        yield 'domínio com endereço' => [['hosts' => ['https://a.example/x']] + self::ADS, 'hosts'];
        yield 'qualquer domínio' => [['hosts' => ['*']] + self::ADS, 'hosts'];
        yield 'página de fora' => [['routes' => ['https://a.example']] + self::ADS, 'routes'];
        yield 'evento sem nome' => [['events' => [['routes' => ['/*']]]] + self::ADS, 'events.0.name'];
        yield 'evento de clique sem dizer em quê' => [['events' => [['name' => 'a', 'on' => 'click']]] + self::ADS, 'events.0.selector'];
        yield 'evento que lê o que a pessoa digitou' => [['events' => [['name' => 'a', 'on' => 'click', 'selector' => 'a', 'params' => ['x' => '{attr:value}']]]] + self::ADS, 'events.0.params'];
        yield 'nome que mexe em objetos' => [['events' => [['name' => 'a', 'params' => ['__proto__' => 1]]]] + self::ADS, 'events.0.params'];
        yield 'script sem https' => [['provider' => 'custom', 'id' => 'x', 'config' => ['name' => 'X', 'script_url' => 'http://a.example.com/a.js']], 'config.script_url'];
        yield 'script embutido' => [['provider' => 'custom', 'id' => 'x', 'config' => ['name' => 'X', 'script_url' => 'data:text/javascript,alert(1)']], 'config.script_url'];
        yield 'atributo que executa' => [['provider' => 'custom', 'id' => 'x', 'config' => ['name' => 'X', 'script_url' => 'https://a.example.com/a.js', 'attributes' => ['onload' => 'alert(1)']]], 'config.attributes.onload'];
        yield 'origem que abre tudo' => [['provider' => 'custom', 'id' => 'x', 'config' => ['name' => 'X', 'script_url' => 'https://a.example.com/a.js', 'origins' => ['script' => ["'unsafe-inline'"]]]], 'config.origins.script'];
        yield 'origem com curinga' => [['provider' => 'custom', 'id' => 'x', 'config' => ['name' => 'X', 'script_url' => 'https://a.example.com/a.js', 'origins' => ['script' => ['https://*']]]], 'config.origins.script'];
        yield 'sem dizer a empresa' => [['provider' => 'custom', 'id' => 'x', 'config' => ['script_url' => 'https://a.example.com/a.js']], 'config.name'];
    }

    /** @param array<string, mixed> $item */
    #[DataProvider('wrong')]
    public function testWrongItemsAreExplainedAndNothingIsSaved(array $item, string $field): void
    {
        $o = self::$site->call('settings_update', ['settings' => ['integrations.tracking' => [$item], 'site.name' => 'Outro nome']]);
        self::assertSame('invalid_settings', Data::str($o->data, 'error.code'));
        self::assertContains('integrations.tracking.0.' . $field, array_column(Data::maps($o->data, 'error.details.problems'), 'field'), Json::encode($o->data));
        self::assertSame([], self::$site->ok('settings_get', ['prefix' => 'integrations.'])['settings']['integrations.tracking'] ?? null);
        self::assertSame('Casa Aroeira', self::$site->get(Settings::class)->str('site.name'));
    }

    public function testEventsOfThePageCarryWhatTheBrowserNeeds(): void
    {
        $events = [
            ['on' => 'pageview', 'routes' => ['/oferta*'], 'name' => 'lp_view', 'params' => ['source' => '{query:utm_source}']],
            ['on' => 'scroll', 'depths' => [75, 25, 50, 25], 'routes' => ['/oferta*'], 'name' => 'lp_scroll', 'params' => ['depth' => '{depth}']],
            ['on' => 'click', 'selector' => ' [data-cta] a:not(.x), a[href="/a>b"] ', 'name' => 'cta_click', 'params' => ['section' => '{attr:data-cta}', 'de' => 'em {path}'], 'once' => true],
            ['on' => 'form_submit', 'name' => 'generate_lead', 'params' => ['form_id' => '{form}'], 'form' => 'contato', 'once' => false],
            ['on' => 'custom', 'name' => 'begin_signup', 'params' => ['method' => 'email', 'modelo' => '{"tipo": "a"}']],
        ];
        $item = ['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-ABC1234567', 'linker_domains' => ['Exemplo.com', 'loja.exemplo.com', 'exemplo.com']], 'events' => $events];
        self::page('/oferta-de-maio');
        self::save([$item]);
        $b = new Browser(self::$site);
        $data = self::data($b->get('/oferta-de-maio')->body())[0];
        self::assertSame(['exemplo.com', 'loja.exemplo.com'], Data::strings($data, 'config.linker_domains'));
        self::assertEquals([
            ['on' => 'pageview', 'name' => 'lp_view', 'params' => ['source' => '{query:utm_source}']],
            ['on' => 'scroll', 'depths' => [25, 50, 75], 'name' => 'lp_scroll', 'params' => ['depth' => '{depth}']],
            ['on' => 'click', 'selector' => '[data-cta] a:not(.x), a[href="/a>b"]', 'once' => true, 'name' => 'cta_click', 'params' => ['section' => '{attr:data-cta}', 'de' => 'em {path}']],
            ['on' => 'form_submit', 'form' => 'contato', 'name' => 'generate_lead', 'params' => ['form_id' => '{form}']],
            ['on' => 'custom', 'name' => 'begin_signup', 'params' => ['method' => 'email', 'modelo' => '{"tipo": "a"}']],
        ], Data::maps($data, 'events'));
        self::assertSame(['click', 'form_submit', 'custom'], array_column(Data::maps(self::data($b->get('/')->body())[0], 'events'), 'on'), 'fora das páginas dele, o evento nem chega ao navegador');
        // O que settings_get devolve pode voltar inteiro.
        $saved = Data::maps(Data::map(self::$site->ok('settings_get', ['prefix' => 'integrations.']), 'settings'), 'integrations.tracking');
        self::save($saved);
        self::assertEquals($saved, Data::maps(Data::map(self::$site->ok('settings_get', ['prefix' => 'integrations.']), 'settings'), 'integrations.tracking'));
    }

    public function testAParameterOfTheAddressNeedsToBeACampaignOne(): void
    {
        $item = ['events' => [['name' => 'a', 'params' => ['plano' => '{query:plano}', 'clique' => '{query:gclid}', 'itens' => [['origem' => 'de {query:plano}', 'n' => 1]]]]]] + self::ADS;
        self::assertSame('invalid_settings', Data::str(self::$site->call('settings_update', ['settings' => ['integrations.tracking' => [$item]]])->data, 'error.code'));
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [$item], 'links.campaign_params' => 'plano, cupom']]);
        self::assertArrayNotHasKey('warnings', $r, 'os dois juntos valem');
        $params = static fn (): mixed => Data::maps(self::data((new Browser(self::$site))->get('/')->body())[0], 'events')[0]['params'];
        self::assertEquals(['plano' => '{query:plano}', 'clique' => '{query:gclid}', 'itens' => [['origem' => 'de {query:plano}', 'n' => 1]]], $params());
        $r = self::$site->ok('settings_update', ['settings' => ['links.campaign_params' => 'cupom']]);
        self::assertStringContainsString('no longer in links.campaign_params', implode(' ', Data::strings($r, 'warnings')));
        self::assertEquals(['clique' => '{query:gclid}', 'itens' => [['n' => 1]]], $params(), 'o que deixou de ser de campanha não sai mais da página');
    }

    public function testPreferencesOnlyLoadWithTheCategoryOn(): void
    {
        $item = ['id' => 'chat', 'provider' => 'custom', 'category' => 'preferences', 'config' => ['name' => 'Conversa', 'script_url' => 'https://chat.example.com/a.js']];
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [$item]]]);
        self::assertStringContainsString('"chat" is in the preferences category, which is off', implode(' ', Data::strings($r, 'warnings')));
        $b = (new Browser(self::$site))->login();
        self::assertStringContainsString('isto não carrega: chat.', $b->get('/painel/pessoas/cookies')->text());
        self::assertStringNotContainsString('Conversa', $b->get('/')->text());
        self::assertArrayNotHasKey('warnings', self::$site->ok('settings_update', ['settings' => ['consent.preferences' => true]]));
        self::assertStringNotContainsString('isto não carrega', $b->get('/painel/pessoas/cookies')->text());
        $html = $b->get('/')->body();
        self::assertStringContainsString('data-categoria="preferencias" data-item="chat"', $html);
        self::assertStringContainsString('Parte dos dados vai para Conversa.', $b->text());
        // Dentro de um contêiner, ela se soma às outras.
        self::save([['config' => ['container_id' => 'GTM-ABC1234', 'services' => ['google_tag'], 'others' => [['name' => 'Conversa', 'category' => 'preferences', 'origins' => ['script' => ['https://chat.example.com']]]]]] + self::GTM]);
        self::assertStringContainsString('data-categoria="estatisticas preferencias" data-item="conteiner"', $b->get('/')->body());
        self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [], 'consent.preferences' => false]]);
    }

    public function testTheNoticeNamesWhoReceivesDataAndAsksAgain(): void
    {
        $version = static fn (): string => self::$site->again()->get(Settings::class)->str('consent.version');
        $before = $version();
        $b = new Browser(self::$site);
        self::assertStringContainsString('Os dados ficam só neste site.', $b->get('/')->text());
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-ABC1234567']], ['id' => 'meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '123456789012345']]]]]);
        self::assertArrayNotHasKey('warnings', $r);
        $asked = $version();
        self::assertNotSame($before, $asked, 'quem aceitou sem saber da empresa é perguntado de novo');
        $text = $b->get('/')->text();
        self::assertStringNotContainsString('Os dados ficam só neste site.', $text);
        self::assertStringContainsString('Parte dos dados vai para Google.', $text);
        self::assertStringContainsString('ferramentas de anúncio de Meta', $text);
        self::save([['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-ABC1234567']]]);
        self::assertSame($asked, $version(), 'uma empresa a menos não incomoda ninguém');
        $names = array_column(Data::maps(self::$site->ok('settings_get', ['prefix' => 'privacy.']), 'tracking_cookies'), 'name');
        self::assertSame(['_ga', '_ga_*'], $names);

        $r = self::$site->ok('settings_update', ['settings' => ['consent.enabled' => false]]);
        self::assertStringContainsString('no tracking service ever loads', implode(' ', Data::strings($r, 'warnings')));
        $r = self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [['hosts' => ['producao.example']] + self::ADS]]]);
        self::assertStringContainsString('does not list casa.example', implode(' ', Data::strings($r, 'warnings')));
    }

    public function testTheChangeIsInTheAuditLog(): void
    {
        self::save([self::ADS]);
        self::assertStringContainsString('AW-123456789', Json::encode(self::$site->ok('audit_query', ['action' => 'tool.settings_update'])), 'quem ligou o quê fica registrado');
    }

    public function testCampaignSettingsAreCheckedTheSameWayForAgentsAndPanel(): void
    {
        $ok = static fn (string $k, string $v): mixed => Data::map(self::$site->ok('settings_update', ['settings' => [$k => $v]]), 'updated')[$k] ?? null;
        self::assertSame('app.exemplo.com.br, loja.exemplo.com.br', $ok('links.campaign_hosts', ' App.Exemplo.com.br;loja.exemplo.com.br  app.exemplo.com.br'));
        self::assertSame('gclid=casa_gclid, _fbp=_fbp', $ok('links.campaign_cookies', 'gclid=casa_gclid ; _fbp'));
        self::assertSame('casa.example', $ok('links.campaign_cookie_domain', '.Casa.example'));
        foreach (['links.campaign_hosts' => ['não é domínio', '*', '10.0.0.1'], 'links.campaign_cookies' => ['x=ap_sessao', 'x=PHPSESSID', 'x=__Host-id', 'x y=1'], 'links.campaign_cookie_domain' => ['outro.example', 'example', 'https://casa.example', 'acasa.example', 'sub.casa.example', 'com.br']] as $k => $list) {
            foreach ($list as $v) {
                $o = self::$site->call('settings_update', ['settings' => [$k => $v]]);
                self::assertSame('invalid_settings', Data::str($o->data, 'error.code', 'aceitou'), "$k: $v");
            }
        }
        $ok('links.campaign_hosts', '');
    }

    public function testTheCookieDomainIsTheOneOfTheSiteOrAbove(): void
    {
        self::assertSame(['exemplo.com.br', ''], CampaignLinks::domain('exemplo.com.br', 'www.exemplo.com.br'));
        self::assertSame(['', ''], CampaignLinks::domain('', 'www.exemplo.com.br'));
        foreach (['com.br' => 'exemplo.com.br', 'co.uk' => 'a.co.uk', 'github.io' => 'alguem.github.io', 'xemplo.com.br' => 'exemplo.com.br', 'app.exemplo.com.br' => 'www.exemplo.com.br'] as $domain => $host) {
            self::assertNotSame('', CampaignLinks::domain($domain, $host)[1], "$domain em $host");
        }
        // Nomes das plataformas de anúncio não são nossos, e "ref" só entra com um cookie escolhido.
        self::assertSame(['gclid' => 'casa_gclid', 'oppref' => 'oppref'], CampaignLinks::kept(['oppref'], 'gclid=casa_gclid, _fbp'));

        $b = new Browser(self::$site);
        self::assertStringNotContainsString('data-dominio=', $b->get('/')->body());
        self::$site->ok('settings_update', ['settings' => ['links.campaign_cookie_domain' => 'casa.example', 'links.campaign_cookies' => 'gclid=casa_gclid', 'links.campaign_params' => 'oppref']]);
        self::assertMatchesRegularExpression('#interativo\.js[^>]* data-dominio="casa\.example" data-guardar="gclid=casa_gclid&amp;oppref=oppref"#', $b->get('/')->body());
        self::assertStringContainsString('casa_gclid', Data::str(self::$site->ok('settings_get', ['prefix' => 'privacy.']), 'tracking_cookies.0.name'), 'quem visita precisa poder saber');
    }

    public function testThePanelAddsChangesAndRemovesAService(): void
    {
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        self::assertSame(200, $b->status(), $b->text());
        self::assertStringContainsString('Nenhum serviço de fora', $b->text());
        $in = ['antes' => '', 'id' => 'meta', 'provider' => 'meta_pixel', 'account' => '123456789012345', 'category' => '', 'hosts' => '', 'routes' => "/*\n", 'events' => '[{"name": "Lead", "routes": ["/obrigado*"]}]', 'options' => '', 'enabled' => '1', 'acao' => 'salvar'];
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['account' => 'x'] + $in)->status());
        self::assertStringContainsString('Confira o número do pixel', $b->text());
        self::assertStringContainsString('value="meta"', $b->body(), 'o que a pessoa escreveu continua na tela');
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['events' => 'não é JSON'] + $in)->status());
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['category' => 'statistics'] + $in)->status());
        self::assertSame(200, $b->post('/painel/pessoas/cookies/servicos', $in)->status(), $b->text());
        $saved = self::$site->again()->get(Settings::class)->get('integrations.tracking');
        self::assertEquals([['id' => 'meta', 'provider' => 'meta_pixel', 'enabled' => true, 'category' => 'marketing', 'hosts' => ['casa.example'], 'routes' => ['/*'], 'config' => ['pixel_id' => '123456789012345'], 'events' => [['on' => 'pageview', 'routes' => ['/obrigado*'], 'name' => 'Lead', 'params' => []]]]], $saved);
        self::assertStringContainsString('_fbp', $b->get('/painel/pessoas/cookies')->text());
        self::assertStringContainsString('123456789012345', $b->get('/painel/pessoas/cookies?servico=meta')->body());
        self::assertSame(404, $b->get('/painel/pessoas/cookies?servico=nada')->status());
        $b->get('/painel/pessoas/cookies?servico=meta')->post('/painel/pessoas/cookies/servicos', ['antes' => 'meta', 'enabled' => ''] + $in);
        self::assertStringContainsString('Desligado', $b->text());
        $google = ['antes' => 'meta', 'provider' => 'google_tag', 'account' => 'G-ABC1234567', 'linker' => 'loja.example, exemplo.com.br'] + $in;
        self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['linker' => 'https://loja.example'] + $google)->status());
        self::assertStringContainsString('Confira os domínios ligados', $b->text());
        self::assertStringContainsString('value="https://loja.example"', $b->body());
        foreach (['[{"name": "a", "on": "click"}]' => 'Confira o "selector"', '[{"name": "a", "on": "scroll", "depths": [0]}]' => 'Confira os "depths"', '[{"name": "a", "params": {"x": "{query:email}"}}]' => 'Confira os "params"'] as $events => $says) {
            self::assertSame(422, $b->post('/painel/pessoas/cookies/servicos', ['events' => $events] + $google)->status());
            self::assertStringContainsString($says, $b->text());
        }
        self::assertSame(200, $b->post('/painel/pessoas/cookies/servicos', $google)->status(), $b->text());
        self::assertSame(['loja.example', 'exemplo.com.br'], Data::strings(Data::maps(['x' => self::$site->again()->get(Settings::class)->get('integrations.tracking')], 'x')[0], 'config.linker_domains'));
        $edit = $b->get('/painel/pessoas/cookies?servico=meta')->body();
        self::assertStringContainsString('value="loja.example, exemplo.com.br"', $edit);
        self::assertStringNotContainsString('linker_domains', $edit, 'o campo próprio já diz isso');
        $b->post('/painel/pessoas/cookies/servicos', ['antes' => 'meta', 'acao' => 'tirar']);
        self::assertSame([], self::$site->again()->get(Settings::class)->get('integrations.tracking'));
        self::assertSame(422, $b->post('/painel/pessoas/integracoes', ['acao' => 'campanha', 'campaign_hosts' => '', 'campaign_params' => '', 'campaign_cookies' => '', 'campaign_cookie_domain' => 'outro.example'])->status());
        self::assertStringContainsString('Confira o domínio dos cookies', $b->text());
    }
}
