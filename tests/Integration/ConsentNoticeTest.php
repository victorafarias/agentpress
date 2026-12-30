<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Analytics\ConsentNotice;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** O dono escolhe o lugar, os textos e as cores do aviso. As regras da escolha não mudam. */
final class ConsentNoticeTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        self::$site->ok('settings_update', ['settings' => ['consent.text' => null, 'consent.button_labels' => null, 'consent.colors' => null, 'consent.surface' => 'auto', 'consent.layout' => 'bar',
            'consent.card' => null, 'consent.fonts' => null, 'consent.buttons' => null, 'consent.hide_title' => false, 'consent.close_button' => false, 'consent.blocking' => false, 'consent.preferences' => false]]);
        parent::tearDown();
    }

    /** @param array<string, mixed> $s */
    private static function set(array $s): void
    {
        self::$site->ok('settings_update', ['settings' => $s]);
    }

    private static function version(): string
    {
        return self::$site->again()->get(Settings::class)->str('consent.version');
    }

    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    public function testWithoutChoicesTheNoticeIsTheOneFromBefore(): void
    {
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertStringContainsString('<section class="consentimento" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="barra"', $h);
        self::assertStringNotContainsString('.consentimento{', self::css($h), 'as cores são as da página');
        self::assertMatchesRegularExpression('#data-decidir="aceitar">Aceitar</button><button type="button" data-decidir="recusar">Recusar</button>#', $h);
        // Nenhuma das opções novas muda o que já estava no ar.
        self::assertMatchesRegularExpression('#data-lugar="barra" data-versao="[^"]+" data-base="" hidden><div class="consentimento-dentro"><div><h2 id="consentimento-titulo" tabindex="-1">#', $h);
        self::assertMatchesRegularExpression('#<button type="button" data-decidir="escolher" data-salvar="Salvar escolha">Escolher</button></div></div></section>#', $h);
        self::assertStringNotContainsString('preferencias', $h);
        self::set(['consent.layout' => 'card_bottom_right']);
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertStringContainsString('<section class="consentimento consentimento-cartao" aria-labelledby', $h);
        self::assertStringNotContainsString('--aviso-', self::css($h));
    }

    public function testTheCardTakesAnotherShape(): void
    {
        $asked = self::version();
        self::set(['consent.layout' => 'card_bottom_right', 'consent.card' => ['width' => 526, 'mobile' => 'full_width']]);
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertStringContainsString('<section class="consentimento consentimento-cartao consentimento-largo"', $h);
        self::assertStringContainsString('.consentimento-cartao{--aviso-largura:526px;}', self::css($h));
        self::assertStringNotContainsString('style=', $h);
        self::set(['consent.card' => ['offset' => 0]]);
        self::assertStringContainsString('.consentimento-cartao{--aviso-largura:526px;--aviso-margem:0px;}', self::css((new Browser(self::$site))->get('/')->body()), 'muda só o que veio');
        self::set(['consent.layout' => 'bar']);
        self::assertStringNotContainsString('consentimento-largo', (new Browser(self::$site))->get('/')->body());
        self::assertSame($asked, self::version());
        foreach ([['width' => 319], ['width' => 721], ['width' => '526'], ['width' => 500.5], ['offset' => 49], ['offset' => -1], ['mobile' => 'tela'], ['altura' => 1], 'largo'] as $bad) {
            $o = self::$site->call('settings_update', ['settings' => ['consent.card' => $bad]]);
            self::assertSame('consent.card', Data::str($o->data, 'error.details.problems.0.field'), Json::encode($bad));
        }
        self::set(['consent.card' => null]);
        self::assertEquals(ConsentNotice::CARD, self::$site->again()->get(Settings::class)->get('consent.card'));
    }

    public function testTheNoticeCanHideTheTitleCloseAndStopThePage(): void
    {
        $asked = self::version();
        self::set(['consent.hide_title' => true, 'consent.close_button' => true, 'consent.blocking' => true]);
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertStringContainsString('aria-labelledby="consentimento-titulo"', $h);
        self::assertStringContainsString('<h2 id="consentimento-titulo" class="so-leitor" tabindex="-1">Cookies neste site</h2>', $h, 'o nome continua para quem ouve a página');
        self::assertMatchesRegularExpression('#<section class="consentimento consentimento-bloqueia consentimento-fecha" role="dialog" aria-modal="true"[^>]* data-lugar="barra"[^>]* data-bloqueia hidden>#', $h);
        self::assertStringContainsString('data-fechar-aviso aria-label="Fechar sem aceitar" data-manter="Fechar e manter a escolha"', $h);
        self::assertSame($asked, self::version());
    }

    public function testEachButtonHasItsOrderAndColors(): void
    {
        $asked = self::version();
        $r = self::$site->ok('settings_update', ['settings' => ['consent.buttons' => ['order' => ['customize', 'reject_all', 'accept_all'], 'colors' => ['customize' => ['background' => '#FFFFFF', 'text' => '#333333', 'border' => '#999999']]]]]);
        self::assertArrayNotHasKey('warnings', $r, 'aceitar e recusar continuam iguais');
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertMatchesRegularExpression('#data-decidir="escolher".*data-decidir="recusar".*data-decidir="aceitar"#s', $h);
        self::assertStringContainsString('class="consentimento consentimento-ordem"', $h);
        $css = self::css($h);
        self::assertStringContainsString('[data-decidir=escolher]{--aviso-botao:#ffffff;--aviso-botao-texto:#333333;--aviso-botao-borda:#999999;}', $css);
        self::assertStringNotContainsString('[data-decidir=aceitar]', $css);
        $even = ['background' => '#0b5d3b', 'text' => '#ffffff'];
        self::assertArrayNotHasKey('warnings', self::$site->ok('settings_update', ['settings' => ['consent.buttons' => ['colors' => ['accept_all' => $even, 'reject_all' => $even]]]]));
        self::assertSame($asked, self::version());

        $r = self::$site->ok('settings_update', ['settings' => ['consent.buttons' => ['colors' => ['reject_all' => null]]]]);
        self::assertStringContainsString('accept_all and reject_all have different colors', implode(' ', Data::strings($r, 'warnings')));
        self::assertStringContainsString('Aceitar e recusar estão com cores diferentes.', (new Browser(self::$site))->login()->get('/painel/pessoas/cookies')->text());

        foreach ([['background' => '#777777', 'text' => '#888888'], ['text' => '#0b5d3c']] as $bad) {
            $o = self::$site->call('settings_update', ['settings' => ['consent.buttons' => ['colors' => ['accept_all' => $bad]]]]);
            self::assertSame('consent.buttons.colors.accept_all.text', Data::str($o->data, 'error.details.problems.0.field'), Json::encode($bad));
            self::assertStringContainsString('needs 4.5', Data::str($o->data, 'error.details.problems.0.problem'));
        }
        foreach ([['order' => ['accept_all', 'customize']], ['order' => ['accept_all', 'accept_all', 'reject_all']], ['order' => ['accept_all', 'reject_all', 'save']], ['colors' => ['save' => $even]], ['colors' => ['accept_all' => ['fundo' => '#000000']]], ['colors' => ['accept_all' => ['border' => 'red']]], ['tamanho' => 1], 'verde'] as $bad) {
            $o = self::$site->call('settings_update', ['settings' => ['consent.buttons' => $bad]]);
            self::assertSame('consent.buttons', Data::str($o->data, 'error.details.problems.0.field'), Json::encode($bad));
        }
        self::set(['consent.buttons' => null]);
        self::assertEquals(ConsentNotice::BUTTONS, self::$site->again()->get(Settings::class)->get('consent.buttons'));
    }

    public function testPreferencesIsAThirdCategory(): void
    {
        self::set(['consent.text' => ['categories' => ['preferences' => 'Guardam o idioma.']]]);
        $before = self::version();
        self::assertStringNotContainsString('Guardam o idioma.', (new Browser(self::$site))->get('/')->body());
        self::set(['consent.preferences' => true]);
        $asked = self::version();
        self::assertNotSame($before, $asked, 'uma categoria a mais é outra pergunta');
        $h = (new Browser(self::$site))->get('/')->body();
        self::assertStringContainsString('<input type="checkbox" name="preferencias"><b>Preferências<span>Guardam o idioma.</span></b>', $h, 'desmarcada até a pessoa escolher');
        self::set(['consent.preferences' => false]);
        self::assertSame($asked, self::version(), 'uma a menos não incomoda ninguém');
        self::set(['consent.text' => ['categories' => ['preferences' => 'Outro texto.']]]);
        self::assertSame($asked, self::version(), 'ninguém leu este texto');
        self::assertStringContainsString('{\"statistics\", \"marketing\", \"preferences\"}', Json::encode(self::$site->call('settings_update', ['settings' => ['consent.text' => ['x' => 'y']]])->data));
    }

    public function testEachPlaceKeepsTheRulesOfTheChoice(): void
    {
        $b = new Browser(self::$site);
        foreach (['card_bottom_right' => 'consentimento consentimento-cartao', 'card_bottom_left' => 'consentimento consentimento-cartao consentimento-esquerda', 'modal_center' => 'consentimento consentimento-centro'] as $layout => $class) {
            self::set(['consent.layout' => $layout]);
            $h = $b->get('/')->body();
            self::assertStringContainsString('<section class="' . $class . '"', $h);
            self::assertSame($layout === 'modal_center', str_contains($h, 'role="dialog" aria-modal="true"'));
            foreach (['estatisticas', 'marketing'] as $name) {
                self::assertStringContainsString('<input type="checkbox" name="' . $name . '"><b>', $h, 'desmarcada até a pessoa escolher');
            }
            self::assertSame(3, preg_match_all('#<button type="button" data-decidir="[a-z]+"#', $h), 'os três botões iguais');
        }
        $o = self::$site->call('settings_update', ['settings' => ['consent.layout' => 'tela_toda']]);
        self::assertStringContainsString('card_bottom_right', Json::encode($o->data));
    }

    public function testTextsAndLabelsAskAgain(): void
    {
        $before = self::version();
        self::set(['consent.text' => ['title' => 'Biscoitos <b>nossos</b>', 'description' => "Primeira linha.\nSegunda.", 'categories' => ['statistics' => 'Só contagem.', 'marketing' => 'Só anúncios.'], 'policy_link_label' => 'Nossa política'], 'privacy.policy_path' => '/privacidade']);
        $asked = self::version();
        self::assertNotSame($before, $asked);
        $h = (new Browser(self::$site))->get('/')->body();
        foreach (['Biscoitos &lt;b&gt;nossos&lt;/b&gt;', "Primeira linha.<br />\nSegunda.", '<span>Só contagem.</span>', '<span>Só anúncios.</span>', '>Nossa política</a>'] as $x) {
            self::assertStringContainsString($x, $h);
        }
        // Um texto simples, como até a 0.9.3, muda só a descrição; "" volta ao do sistema.
        self::set(['consent.text' => 'Só a descrição.']);
        self::assertSame(['Biscoitos <b>nossos</b>', 'Só a descrição.'], [self::text()['title'], self::text()['description']]);
        self::set(['consent.text' => ['title' => '']]);
        self::assertStringContainsString('Cookies neste site', (new Browser(self::$site))->get('/')->text());
        $asked = self::version();
        self::set(['consent.text' => ['title' => ''], 'consent.layout' => 'card_bottom_left']);
        self::assertSame($asked, self::version(), 'o mesmo texto em outro lugar não pergunta de novo');
        self::set(['consent.button_labels' => ['accept_all' => 'Aceitar tudo', 'reject_all' => 'Só os necessários']]);
        self::assertNotSame($asked, self::version());
        self::assertStringContainsString('data-decidir="recusar">Só os necessários</button>', (new Browser(self::$site))->get('/')->body());
        foreach ([['consent.button_labels' => ['accept_all' => 'Ok', 'reject_all' => 'OK']], ['consent.button_labels' => ['aceitar' => 'x']], ['consent.text' => ['titulo' => 'x']], ['consent.text' => ['categories' => ['necessary' => 'x']]], ['consent.text' => ['title' => ['x']]]] as $bad) {
            self::assertSame('invalid_settings', Data::str(self::$site->call('settings_update', ['settings' => $bad])->data, 'error.code'), Json::encode($bad));
        }
        self::set(['privacy.policy_path' => '']);
    }

    /** @return array{title: string, description: string, categories: array{statistics: string, marketing: string, preferences: string}, policy_link_label: string} */
    private static function text(): array
    {
        return ConsentNotice::text(self::$site->again()->get(Settings::class)->get('consent.text'));
    }

    public function testColorsMustBeReadable(): void
    {
        $asked = self::version();
        self::set(['consent.surface' => 'dark']);
        $css = self::css((new Browser(self::$site))->get('/')->body());
        self::assertMatchesRegularExpression('/\.consentimento\{--fundo:#[0-9a-f]{6};--superficie:/', $css, 'um site claro com o aviso escuro');
        self::set(['consent.surface' => 'custom', 'consent.colors' => ['background' => '#0b1d3a', 'text' => '#ffffff', 'button_bg' => '#ffffff', 'button_text' => '#0b1d3a']]);
        self::assertStringContainsString('--fundo:#0b1d3a;--superficie:#ffffff;--texto:#ffffff;', self::css((new Browser(self::$site))->get('/')->body()));
        self::assertSame($asked, self::version(), 'cor não é informação: ninguém é perguntado de novo');
        foreach ([['text' => '#777777'], ['button_text' => '#cccccc'], ['accent' => '#0b1d3b'], ['background' => 'blue'], ['fundo' => '#000000']] as $bad) {
            $o = self::$site->call('settings_update', ['settings' => ['consent.colors' => $bad]]);
            self::assertStringStartsWith('consent.colors', Data::str($o->data, 'error.details.problems.0.field'), Json::encode($bad));
        }
        $o = self::$site->call('settings_update', ['settings' => ['consent.colors' => ['text' => '#777777']]]);
        self::assertMatchesRegularExpression('/contrast [\d.]+, needs 4\.5\). The nearest that works: #[0-9a-f]{6}/', Data::str($o->data, 'error.details.problems.0.problem'));
        self::set(['consent.colors' => null, 'consent.surface' => 'auto']);
        self::assertSame('invalid_settings', Data::str(self::$site->call('settings_update', ['settings' => ['consent.surface' => 'custom']])->data, 'error.code'));
    }

    public function testThePanelChangesTheNotice(): void
    {
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        $in = ['enabled' => '1', 'layout' => 'card_bottom_right', 'surface' => 'light', 'title' => 'Sobre cookies', 'description' => '', 'statistics' => '', 'marketing' => '', 'policy_link_label' => '', 'label_accept_all' => 'Pode', 'label_reject_all' => 'Não', 'color_background' => '', 'color_text' => ''];
        self::assertSame(422, $b->post('/painel/pessoas/cookies', ['color_text' => '#fefefe'] + $in)->status());
        self::assertStringContainsString('Estas cores não dão para ler', $b->text());
        self::assertStringContainsString('value="Sobre cookies"', $b->body());
        self::assertSame(422, $b->post('/painel/pessoas/cookies', ['label_reject_all' => 'pode'] + $in)->status());
        self::assertSame(200, $b->post('/painel/pessoas/cookies', $in)->status(), $b->text());
        $h = (new Browser(self::$site->again()))->get('/')->body();
        self::assertStringContainsString('consentimento-cartao', $h);
        self::assertStringContainsString('Sobre cookies', $h);
        self::assertStringContainsString('data-decidir="aceitar">Pode</button>', $h);

        $more = ['card_width' => '526', 'card_offset' => '', 'card_mobile' => 'full_width', 'order' => 'reject_all accept_all customize', 'hide_title' => '1', 'close_button' => '1', 'blocking' => '1', 'preferences' => '1', 'preferences_text' => 'Guardam o idioma.', 'button_accept_all_background' => '#0b5d3b', 'button_accept_all_text' => '#ffffff'] + $in;
        foreach (['Confira o formato do cartão' => ['card_width' => '900'], 'Confira a ordem e as cores dos botões' => ['order' => 'accept_all'], 'Estas cores não dão para ler' => ['button_accept_all_text' => '#0b5d3c']] as $says => $bad) {
            self::assertSame(422, $b->post('/painel/pessoas/cookies', $bad + $more)->status());
            self::assertStringContainsString($says, $b->text());
            self::assertStringContainsString('value="' . array_values($bad)[0] . '"', $b->body() . ' value="accept_all"');
        }
        self::assertSame(200, $b->post('/painel/pessoas/cookies', $more)->status(), $b->text());
        self::assertStringContainsString('Aceitar e recusar estão com cores diferentes.', $b->text());
        $s = self::$site->again()->get(Settings::class);
        self::assertEquals([['width' => 526, 'offset' => 16, 'mobile' => 'full_width'], true, true, true, true], [$s->get('consent.card'), $s->get('consent.hide_title'), $s->get('consent.close_button'), $s->get('consent.blocking'), $s->get('consent.preferences')]);
        self::assertSame(['reject_all', 'accept_all', 'customize'], ConsentNotice::buttons($s->get('consent.buttons'))['order']);
        self::assertMatchesRegularExpression('#<option value="reject_all accept_all customize" selected>#', $b->body());
        self::assertMatchesRegularExpression('#name="blocking"[^>]* checked#', $b->body());
        self::assertStringContainsString('Guardam o idioma.', (new Browser(self::$site->again()))->get('/')->body());
    }

    private static function sheet(): string
    {
        return self::css((new Browser(self::$site->again()))->get('/')->body());
    }

    /** O teste de aceite pedido, do lado do servidor. Que a letra aparece, quem confere é tests/navegador/aviso.spec.ts. */
    public function testTheNoticeShowsInTheFontOfTheSite(): void
    {
        $file = dirname(__DIR__, 2) . '/node_modules/@fontsource-variable/bitter/files/bitter-latin-wght-normal.woff2';
        if (!is_file($file)) {
            self::markTestSkipped('sem os pacotes de fonte');
        }
        $font = self::$site->get(MediaLibrary::class)->add((string) file_get_contents($file), 'marca.woff2', '', '', null, self::$site->actor());
        $theme = static function (array $in): void {
            $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Letras', 'reason' => 'Teste.']), 'changeset_id');
            self::$site->ok('theme_update', ['changeset_id' => $cs] + $in);
            self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        };
        $face = '@font-face{font-family:"Marca da Casa"';

        // Declarada e não usada no tema: nem a página nem o aviso sabem dela, até alguém dizer que ela é a do aviso.
        $theme(['fonts' => ['marca' => ['source' => 'media', 'family' => 'Marca da Casa', 'fallback' => 'serif', 'files' => [['media' => $font->publicId, 'weight' => '100 900']]]]]);
        self::assertStringNotContainsString('Marca da Casa', self::sheet());
        $o = self::$site->call('settings_update', ['settings' => ['consent.fonts' => ['body' => 'outra']]]);
        self::assertStringContainsString('marca', Data::str($o->data, 'error.details.problems.0.problem'));
        $version = self::$site->again()->get(Settings::class)->str('consent.version');
        self::set(['consent.fonts' => ['heading' => 'bitter', 'body' => 'marca']]);
        self::assertSame($version, self::$site->again()->get(Settings::class)->str('consent.version'), 'a letra não muda o que a pessoa aceitou');
        $css = self::sheet();
        self::assertSame(1, substr_count($css, $face));
        self::assertStringContainsString('/assets/fontes/bitter-latin.woff2', $css, 'a do sistema também traz o arquivo');
        self::assertStringContainsString('.consentimento{--fonte-titulo:"Bitter",Georgia,serif;--fonte-texto:"Marca da Casa",', $css);

        // Se a fonte sai do tema, o aviso volta às letras dele, sem erro.
        $theme(['fonts' => ['marca' => null]]);
        self::assertStringContainsString('.consentimento{--fonte-titulo:"Bitter",Georgia,serif;}', self::sheet());
        self::set(['consent.fonts' => null]);
        self::assertStringNotContainsString('.consentimento{', self::sheet());

        // Como letra do tema ela vale para a página toda, e o aviso a herda sem ajuste nenhum.
        $theme(['fonts' => ['marca' => ['source' => 'media', 'family' => 'Marca da Casa', 'files' => [['media' => $font->publicId, 'weight' => '100 900']]]], 'type' => ['heading' => 'marca', 'body' => 'marca']]);
        $css = self::sheet();
        self::assertSame(1, substr_count($css, $face));
        self::assertMatchesRegularExpression('/:root\{[^}]*--fonte-titulo:"Marca da Casa",[^}]*--fonte-texto:"Marca da Casa",/', $css);
        self::assertStringNotContainsString('.consentimento{', $css);
        $theme(['type' => ['heading' => 'system-sans', 'body' => 'system-sans']]);
    }

    /** Em um pacote, a fonte e o ajuste podem chegar juntos, e a prévia já mostra o aviso com as letras, as cores e as medidas novas. */
    public function testThePreviewShowsTheNoticeAsItWillLook(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Aviso', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['consent.fonts' => ['body' => 'karla'], 'consent.layout' => 'card_bottom_right', 'consent.card' => ['width' => 526], 'consent.surface' => 'custom', 'consent.colors' => ['background' => '#0b1d3a', 'text' => '#ffffff']]]);
        $html = (new Browser(self::$site))->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url'))->body();
        self::assertStringContainsString('data-previa', $html);
        $css = self::css($html);
        self::assertStringContainsString('--fonte-texto:"Karla"', $css);
        self::assertStringContainsString('--aviso-largura:526px', $css);
        self::assertStringContainsString('.consentimento{--fundo:#0b1d3a', $css);
        self::assertStringNotContainsString('526px', self::sheet());
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testThePanelChoosesTheFontsOfTheNotice(): void
    {
        $b = (new Browser(self::$site))->login()->get('/painel/pessoas/cookies');
        $in = ['enabled' => '1', 'layout' => 'bar', 'surface' => 'auto', 'font_heading' => 'fraunces', 'font_body' => ''];
        self::assertSame(422, $b->post('/painel/pessoas/cookies', ['font_body' => 'sumiu'] + $in)->status());
        self::assertStringContainsString('Escolha as letras do aviso na lista', $b->text());
        self::assertSame(200, $b->post('/painel/pessoas/cookies', $in)->status(), $b->text());
        self::assertStringContainsString('<option value="fraunces" selected>', $b->body());
        self::assertEquals(['heading' => 'fraunces', 'body' => ''], self::$site->again()->get(Settings::class)->get('consent.fonts'));
    }
}
