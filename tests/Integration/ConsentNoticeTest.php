<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Analytics\ConsentNotice;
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
        self::$site->ok('settings_update', ['settings' => ['consent.text' => null, 'consent.button_labels' => null, 'consent.colors' => null, 'consent.surface' => 'auto', 'consent.layout' => 'bar']]);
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

    /** @return array{title: string, description: string, categories: array{statistics: string, marketing: string}, policy_link_label: string} */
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
    }
}
