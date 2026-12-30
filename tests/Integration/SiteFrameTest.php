<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Content\ObjectStore;
use AgentPress\Mcp\Outcome;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** O que o tema decide para o site inteiro: o CSS compartilhado, o cabeçalho que fica na tela, o espaço do topo e o botão que reabre o aviso de cookies. */
final class SiteFrameTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        self::theme(['shape' => ['header' => 'side', 'header_position' => 'static', 'top_space' => 'normal'], 'cookie_button' => null, 'custom_css' => null]);
        parent::tearDown();
    }

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Moldura', 'reason' => 'Teste.']), 'changeset_id');
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function theme(array $changes): array
    {
        $cs = self::open();
        $r = self::$site->ok('theme_update', ['changeset_id' => $cs] + $changes);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $r;
    }

    /** @param array<string, mixed> $changes */
    private static function refused(array $changes): Outcome
    {
        $o = self::$site->call('theme_update', ['changeset_id' => self::open()] + $changes);
        self::assertSame('invalid_theme', Data::str($o->data, 'error.code'), Json::encode($changes) . Json::encode($o->data));

        return $o;
    }

    /** @param array<string, mixed> $page */
    private static function publish(array $page): void
    {
        $cs = self::open();
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Teste'] + $page);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    private static function page(string $path): string
    {
        return (new Browser(self::$site))->get($path)->body();
    }

    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    public function testAnOldThemeStaysTheSame(): void
    {
        $h = self::page('/');
        self::assertStringNotContainsString('data-cabecalho', $h);
        self::assertStringNotContainsString('data-topo', $h);
        self::assertStringNotContainsString('reabrir-cookies', $h);
        self::assertStringContainsString('class="como-link" data-abrir-consentimento', $h, 'o link do rodapé continua sendo o padrão');
        self::assertStringContainsString('--miolo-topo:calc(clamp(2rem,5vw,4rem) * var(--ritmo))', self::css($h));
        $t = self::$site->again()->ok('theme_get');
        self::assertSame(['static', 'normal', 'footer'], [Data::str($t, 'theme.shape.header_position'), Data::str($t, 'theme.shape.top_space'), Data::str($t, 'theme.cookie_button.position')]);
        // O que ninguém escolheu não é gravado: o histórico de um tema antigo não ganha linhas que ninguém mudou.
        self::theme(['name' => 'Outro nome']);
        $stored = self::$site->again()->get(ObjectStore::class)->get('theme', 'site') ?? [];
        self::assertSame([], array_intersect_key(Data::map($stored, 'shape'), ['header_position' => 1, 'top_space' => 1]) + array_intersect_key($stored, ['cookie_button' => 1, 'custom_css' => 1]));
    }

    public function testOneStylesheetReachesTheWholeSiteInAKnownOrder(): void
    {
        $cs = self::open();
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/cartao', 'label' => 'Cartão', 'template' => '<div class="cartao"><p class="selo">{{ props.title }}</p></div>', 'css' => '.selo { color: var(--texto); }', 'schema' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string', 'title' => 'Título']]], 'example' => ['title' => 'Oi']]);
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'page', 'template' => '<article class="miolo"><h1 class="selo">{{ entry.title }}</h1>{{ content() }}</article>', 'css' => '.selo { color: var(--link); }']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Ordem', 'path' => '/ordem', 'page_style' => ['spacing' => 'airy'], 'blocks' => [['component' => 'site/cartao', 'props' => ['title' => 'Oi'], 'style' => ['padding' => 'large']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        $css = ":root { --selo-vao: 0.5rem; }\r\n.selo { color: var(--destaque); padding: var(--selo-vao);\r\n  &:hover { color: var(--texto) } }\r\n.site-topo, .k-core-hero h1 { letter-spacing: 0.02em; }\r\n@keyframes brilha { to { opacity: 0.8 } }\r\n";
        $r = self::theme(['custom_css' => $css]);
        self::assertArrayNotHasKey('custom_css', Data::map($r, 'theme'), 'quem acabou de escrever não precisa ler de novo');
        self::assertSame(strlen(rtrim(str_replace("\r", '', $css))), Data::int($r, 'custom_css_bytes'));
        self::assertSame(rtrim(str_replace("\r", '', $css)), Data::str(self::$site->again()->ok('theme_get'), 'theme.custom_css'), 'guardado como foi escrito, para o agente continuar daqui');

        $out = self::css(self::page('/ordem'));
        $at = static function (string $piece) use ($out): int {
            $i = strpos($out, $piece);
            self::assertIsInt($i, $piece . ' em ' . $out);

            return $i;
        };
        // Tema, componente, modelo, site, página e bloco.
        $order = [$at('--destaque:'), $at('{color:var(--texto);}'), $at('{color:var(--link);}'), $at('.selo:not(.consentimento,.consentimento *){color:var(--destaque);padding:var(--selo-vao);}'), $at(':root:root:root{'), $at('.e-')];
        $sorted = $order;
        sort($sorted);
        self::assertSame($sorted, $order);
        self::assertStringContainsString(':not(.consentimento,.consentimento *):root{--selo-vao:0.5rem;}', $out);
        self::assertStringContainsString('.selo:not(.consentimento,.consentimento *):hover{color:var(--texto);}', $out);
        self::assertStringContainsString('@keyframes brilha{', $out, 'o nome fica como foi escrito, para um componente poder usar a animação');
        foreach (['/', '/nao-existe', '/_ap/membro/entrar'] as $path) {
            self::assertStringContainsString('--selo-vao:0.5rem', self::css(self::page($path)), $path);
        }
        self::theme(['custom_css' => '']);
        self::assertStringNotContainsString('--selo-vao', self::css(self::page('/ordem')));
        self::assertArrayNotHasKey('custom_css', Data::map(self::$site->again()->ok('theme_get'), 'theme'));
        $cs = self::open();
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'page', 'reset' => true]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    public function testTheSharedStylesheetKeepsTheRulesOfTheNoticeAndOfTheColors(): void
    {
        foreach ([
            ".a { color: red }\n.consentimento { display: none }" => [2, 'consent.layout'],
            '[data-decidir=recusar] { opacity: 0 }' => [1, 'consent.buttons'],
            ".x {\n  --aviso-botao: red;\n}" => [2, 'consent.colors'],
            '.x { position: fixed }' => [1, 'shape.header_position'],
            '.x { z-index: 60 }' => [1, 'up to 40'],
            '.x { z-index: calc(20 * 3) }' => [1, 'up to 40'],
            ':root { --fundo: #000 }' => [1, 'where the contrast is checked'],
            '.tipo-page { --texto: #fff }' => [1, 'where the contrast is checked'],
            'body { transform: scale(1) }' => [1, 'off the screen'],
            '* { filter: blur(1px) }' => [1, 'off the screen'],
            '@import url(/x.css);' => [1, 'not allowed in the CSS of the site'],
            '@font-face { font-family: X }' => [1, 'media_upload'],
            '.x { background: url(https://fora.example/x.png) }' => [1, 'only images of this site'],
            ':scope { color: red }' => [1, ':scope'],
            ".x { color: red }\n\n.y { color: red" => [3, 'missing'],
        ] as $bad => [$line, $why]) {
            $p = Data::maps(self::refused(['custom_css' => $bad])->data, 'error.details.problems')[0] ?? [];
            self::assertSame(['custom_css', $line], [Data::str($p, 'field'), Data::int($p, 'line')], $bad);
            self::assertStringContainsString($why, Data::str($p, 'problem'), $bad);
        }
        // O que continua podendo: cor em uma parte do site, medidas em :root e o botão que reabre o aviso.
        self::$site->ok('theme_update', ['changeset_id' => self::open(), 'custom_css' => '.site-rodape { --superficie: #111111; --texto: #ffffff; } :root { --Marca: 2px; --ritmo: 1.1; } main { transform: none; } [data-abrir-consentimento] { font-weight: 600; } .reabrir-cookies { --reabrir-raio: 8px; } .site-topo { z-index: 40; } body::before { transform: none; }']);
    }

    public function testTheSpaceAboveTheContentComesFromTheThemeAndChangesInOnePage(): void
    {
        self::theme(['shape' => ['top_space' => 'small']]);
        self::publish(['path' => '/topo', 'page_style' => ['top_space' => 'none'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Um.</p>']]]]);
        $css = self::css(self::page('/topo'));
        self::assertStringContainsString('--miolo-topo:calc(clamp(1rem,2.5vw,2rem) * var(--ritmo))', $css);
        self::assertStringContainsString('.miolo.miolo.miolo{--miolo-topo:calc(0px * var(--ritmo));}', $css);
        self::assertStringNotContainsString('.miolo.miolo.miolo', self::css(self::page('/')));
        self::refused(['shape' => ['top_space' => '3rem']]);
        $o = self::$site->call('content_create', ['changeset_id' => self::open(), 'type' => 'page', 'title' => 'x', 'path' => '/x', 'page_style' => ['top_space' => '10px']]);
        self::assertStringContainsString('page_style.top_space', Json::encode($o->data));
    }

    public function testTheHeaderStaysOnTheScreen(): void
    {
        self::publish(['path' => '/sem-topo', 'hide_header' => true]);
        foreach (['sticky', 'fixed'] as $position) {
            self::theme(['shape' => ['header_position' => $position]]);
            foreach (['/', '/nao-existe', '/_ap/membro/entrar'] as $path) {
                $h = self::page($path);
                self::assertMatchesRegularExpression('#^<!doctype html><html lang="pt-BR" data-cabecalho="' . $position . '" data-no-alto>#', $h, $path);
                self::assertSame(1, substr_count($h, ' data-topo'), $path);
                self::assertMatchesRegularExpression('#<header data-topo [^>]*class="site-topo #', $h, $path);
            }
            self::assertStringNotContainsString('data-cabecalho', self::page('/sem-topo'), 'sem cabeçalho não há o que prender');
        }

        // O layout próprio aponta outro elemento, ou decide por si.
        $layout = static function (string $twig): string {
            $cs = self::open();
            self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'layout'] + ($twig === '' ? ['reset' => true] : ['template' => $twig]));
            self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

            return self::page('/');
        };
        $h = $layout('<div class="faixa">Aviso</div><div class="topo" data-topo>Casa</div><main id="conteudo">{{ content() }}<header>Dentro</header></main>');
        self::assertStringContainsString('data-cabecalho="fixed"', $h);
        self::assertMatchesRegularExpression('#class="topo" data-topo>Casa#', $h);
        self::assertStringNotContainsString('<header data-topo', $h);
        self::assertStringContainsString('data-cabecalho="sticky"', $layout('<header class="topo" data-topo="sticky">{{ site.header_position }}</header><main id="conteudo">{{ content() }}</main>'));
        self::assertStringContainsString('data-topo="sticky">fixed</header>', self::page('/'));
        self::assertStringNotContainsString('data-cabecalho', $layout('<header class="topo" data-topo="static">Casa</header><main id="conteudo">{{ content() }}</main>'));

        // Sem nada para prender, a página continua no ar e a prévia diz por quê.
        self::assertStringNotContainsString('data-cabecalho', $layout('<div>Casa</div><main id="conteudo">{{ content() }}</main>'));
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'name' => 'Prévia']);
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url');
        self::assertStringContainsString('data-topo in the element that should stay', html_entity_decode((new Browser(self::$site))->get($url)->body()));
        $layout('');
        self::refused(['shape' => ['header_position' => 'floating']]);
    }

    public function testTheButtonThatReopensTheNoticeFollowsTheTheme(): void
    {
        self::publish(['path' => '/campanha', 'hide_header' => true, 'hide_footer' => true]);
        self::theme(['cookie_button' => ['position' => 'bottom_left', 'size' => 'large', 'background' => 'accent', 'shadow' => 'none', 'offset_bottom' => 80]]);
        foreach (['/', '/campanha', '/nao-existe', '/_ap/membro/entrar'] as $path) {
            $h = self::page($path);
            self::assertStringContainsString('<button type="button" class="reabrir-cookies reabrir-esquerda reabrir-icone" data-abrir-consentimento aria-label="Preferências de cookies" title="Preferências de cookies" hidden><svg', $h, $path);
            self::assertStringContainsString('--reabrir-fundo:var(--realce);--reabrir-texto:var(--sobre-realce);--reabrir-tamanho:4rem;--reabrir-sombra:none;--reabrir-baixo:80px;--reabrir-lado:16px', self::css($h), $path);
        }
        // Muda só o que veio. Uma cor fora do tema recebe o texto que se lê sobre ela.
        $r = self::theme(['cookie_button' => ['show' => 'text', 'background' => '#FFE066']]);
        self::assertSame(['bottom_left', 80, '#ffe066'], [Data::str($r, 'theme.cookie_button.position'), Data::int($r, 'theme.cookie_button.offset_bottom'), Data::str($r, 'theme.cookie_button.background')]);
        $h = self::page('/campanha');
        self::assertStringContainsString('data-abrir-consentimento hidden>Preferências de cookies</button>', $h);
        self::assertStringContainsString('--reabrir-fundo:#ffe066;--reabrir-texto:#000000;', self::css($h));

        // Na prévia ele aparece para quem revisa, sem função, e o aviso continua de fora.
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'cookie_button' => ['position' => 'bottom_right']]);
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url');
        $h = (new Browser(self::$site))->get($url)->body();
        self::assertStringContainsString('reabrir-direita" data-abrir-consentimento disabled>', $h);
        self::assertStringNotContainsString('data-consentimento-caixa', $h);

        self::$site->ok('settings_update', ['settings' => ['consent.enabled' => false]]);
        self::assertStringNotContainsString('reabrir-cookies', self::page('/campanha'), 'sem aviso não há o que reabrir');
        self::$site->ok('settings_update', ['settings' => ['consent.enabled' => true]]);
        foreach ([['background' => 'line'], ['background' => 'azul'], ['offset_bottom' => 201], ['offset_side' => -1], ['size' => 'tiny'], ['cor' => '#fff']] as $bad) {
            $o = self::$site->call('theme_update', ['changeset_id' => self::open(), 'cookie_button' => $bad]);
            self::assertContains(Data::str($o->data, 'error.code'), ['invalid_theme', 'invalid_arguments'], Json::encode($bad));
        }
    }
}
