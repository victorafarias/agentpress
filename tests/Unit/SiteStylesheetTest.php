<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Theme\CssScope;
use AgentPress\Theme\CssText;
use AgentPress\Theme\Frame;
use AgentPress\Theme\PageState;
use AgentPress\Theme\TemplateError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O CSS do site inteiro passa pela mesma leitura que o de um componente, e o cabeçalho é achado no que o layout escreveu. */
final class SiteStylesheetTest extends TestCase
{
    private const OUT = ':not(.consentimento,.consentimento *)';

    /** @return iterable<string, array{string, string}> */
    public static function compiled(): iterable
    {
        yield 'seletor simples' => ['.a { color: red }', '.a' . self::OUT . '{color:red;}'];
        yield 'lista e descendente' => ['.a p, main > .b { color: red }', '.a p' . self::OUT . ',main > .b' . self::OUT . '{color:red;}'];
        yield 'estado e pseudo-elemento ficam no fim' => ['a:hover::after { content: "x" }', 'a' . self::OUT . ':hover::after{content:"x";}'];
        yield 'aninhado' => ['.a { color: red; &:focus { color: blue } }', '.a' . self::OUT . '{color:red;}.a' . self::OUT . ':focus{color:blue;}'];
        yield 'regra por tamanho de tela' => ['@media (min-width: 40rem) { .a { color: red } }', '@media (min-width: 40rem){.a' . self::OUT . '{color:red;}}'];
        yield 'animação com o nome escrito' => ['.a { animation: gira 1s } @keyframes gira { to { rotate: 1turn } }', '.a' . self::OUT . '{animation:gira 1s;}@keyframes gira{to{rotate:1turn;}}'];
        yield 'variável com letra maiúscula' => ['.a { --MinhaCor: red; color: var(--MinhaCor) }', '.a' . self::OUT . '{--MinhaCor:red;color:var(--MinhaCor);}'];
    }

    #[DataProvider('compiled')]
    public function testReachesTheWholeSiteExceptTheCookieNotice(string $css, string $expected): void
    {
        self::assertSame($expected, (string) preg_replace('/\s*\n\s*/', '', CssScope::site($css)));
    }

    /** A folha de base tem a mesma proteção sem peso nenhum: com o mesmo seletor, a regra de um componente ganha dela. */
    public function testTheBaseLayerAddsNoWeight(): void
    {
        $out = ':where(:not(.consentimento,.consentimento *))';
        $css = (string) preg_replace('/\s*\n\s*/', '', CssScope::site('h2, .a > p { color: red; &:hover { color: blue } } @media print { .a::before { content: "x" } }', true));
        self::assertSame("h2$out,.a > p$out{color:red;}h2$out:hover,.a > p$out:hover{color:blue;}@media print{.a$out::before{content:\"x\";}}", $css);
        $this->expectException(TemplateError::class);
        CssScope::site('.consentimento { color: red }', true);
    }

    /** Nem o tamanho de uma imagem no próprio CSS nem uma aspa dentro de um comentário confundem quem compacta. */
    public function testCompactingSkipsTextsAndAddresses(): void
    {
        $image = 'url("data:image/svg+xml,' . str_repeat("%3Cg  id='a , b'%3E ", 2500) . '")';
        self::assertSame('.a{background: ' . $image . ',none}', CssText::compact(".a  {\n background:  " . $image . '  ,  none }'));
        self::assertSame("\n.a > b{content:\"/* fica */\"}", CssText::withoutComments("/* não\né \"texto */.a > b{content:\"/* fica */\"}"));
        self::assertSame('.a>b,c{content: "x \\" , y";d: url( a , b )}', CssText::compact('.a > b , c { content: "x \\" , y" ; d: url( a , b ) }'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function refused(): iterable
    {
        yield 'o aviso' => ["\n.consentimento-dentro { color: red }", 2];
        yield 'o aviso pelo atributo' => ['[ data-consentimento-caixa ] { color: red }', 1];
        yield 'preso à tela' => [".a {\n position : FIXED }", 2];
        yield 'acima do aviso' => ['.a { z-index: 41 }', 1];
        yield 'cor do tema em html' => ['html { --destaque: red }', 1];
        yield 'cor do tema em tudo' => ['* { --destaque: red }', 1];
        yield 'filtro no corpo' => ['body.tipo-page { filter: blur(1px) }', 1];
        yield 'fim do elemento de estilo' => ['.a { content: "</style>" }', 1];
        yield 'endereço de fora' => ['.a { background: url(//fora.example/x.png) }', 1];
        yield 'chave sem par' => [".a { color: red }\n}", 2];
    }

    #[DataProvider('refused')]
    public function testRefusesWhatWouldBreakTheNoticeOrTheColors(string $css, int $line): void
    {
        try {
            CssScope::site($css);
            self::fail('Aceito: ' . $css);
        } catch (TemplateError $e) {
            self::assertSame($line, $e->atLine, $e->getMessage());
        }
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function headers(): iterable
    {
        yield 'o primeiro cabeçalho' => ['<header class="t">a</header><main><header>b</header></main>', 'sticky', '<header data-topo class="t">a</header><main><header>b</header></main>', 'sticky'];
        yield 'o que o layout aponta' => ['<header>a</header><nav data-topo>b</nav><main></main>', 'fixed', '<header>a</header><nav data-topo>b</nav><main></main>', 'fixed'];
        yield 'o layout decide' => ['<nav class="x" data-topo="fixed">b</nav><main></main>', 'static', '<nav class="x" data-topo="fixed">b</nav><main></main>', 'fixed'];
        yield 'o layout dispensa' => ['<header data-topo="static">b</header><main></main>', 'sticky', '<header data-topo="static">b</header><main></main>', ''];
        yield 'só dentro do conteúdo' => ['<main><header>b</header></main>', 'sticky', '<main><header>b</header></main>', ''];
        yield 'tema sem cabeçalho preso' => ['<header>b</header><main></main>', 'static', '<header>b</header><main></main>', ''];
        yield 'texto que parece a marca' => ['<header title="a">data-topo</header><main></main>', 'sticky', '<header data-topo title="a">data-topo</header><main></main>', 'sticky'];
    }

    #[DataProvider('headers')]
    public function testFindsTheHeaderInTheLayout(string $html, string $theme, string $out, string $position): void
    {
        [$got, $pos] = Frame::header($html, $theme);
        self::assertSame([$out, $position], [$got, $pos]);
    }

    /** A escolha de uma página ou de um tipo de página vale mais do que a do layout, que é de todas. */
    public function testThePageDecidesOverTheLayout(): void
    {
        $html = '<header data-topo="sticky">b</header><main></main>';
        self::assertSame('fixed', Frame::header($html, 'static', 'fixed')[1]);
        self::assertSame('', Frame::header($html, 'fixed', 'static')[1]);
        self::assertSame('sticky', Frame::header($html, 'fixed')[1]);
        self::assertSame(['<header data-topo>b</header><main></main>', 'sticky', true], Frame::header('<header>b</header><main></main>', 'static', 'sticky'));
    }

    public function testThePageComesBeforeTheMostSpecificTemplate(): void
    {
        $theme = ['templates' => ['entry' => ['header_position' => 'fixed', 'top_space' => 'large'], 'entry:quarto' => ['top_space' => 'none'], 'archive' => ['header_position' => 'sticky']]];
        $s = new PageState();
        self::assertSame('', Frame::own($theme, $s, 'top_space'));
        $s->templates = ['custom-largo', 'entry:quarto', 'entry'];
        self::assertSame(['fixed', 'none'], [Frame::own($theme, $s, 'header_position'), Frame::own($theme, $s, 'top_space')]);
        $s->style = ['top_space' => 'small'];
        self::assertSame(['small', 'none'], [Frame::own($theme, $s, 'top_space'), Frame::ofTemplate($theme, $s, 'top_space')]);
    }

    public function testTheKindsOfPageComeFromAClosedList(): void
    {
        $problems = [];
        $out = Frame::templates(['archive' => ['header_position' => 'fixed', 'top_space' => 'none'], 'search' => ['top_space' => 'small']], ['archive' => ['top_space' => null], 'search' => null, 'entry:post' => ['header_position' => 'static'], 'custom-x' => []], $problems);
        self::assertSame([['archive' => ['header_position' => 'fixed'], 'entry:post' => ['header_position' => 'static']], []], [$out, $problems]);
        self::assertSame([], Frame::templates($out, null, $problems));
        foreach ([['fixed', 'templates'], [['layout' => ['top_space' => 'none']], 'templates.layout'], [['Blog' => ['top_space' => 'none']], 'templates.Blog'], [['page' => 'fixed'], 'templates.page'], [['page' => ['radius' => 'none']], 'templates.page.radius'], [['page' => ['top_space' => '1rem']], 'templates.page.top_space'], [['page' => ['header_position' => ['fixed']]], 'templates.page.header_position']] as [$in, $field]) {
            $problems = [];
            Frame::templates([], $in, $problems);
            self::assertSame([$field], array_column($problems, 'field'), json_encode($in) ?: '');
        }
    }

    public function testTheButtonIsDrawnOnlyWhenTheThemeFixesIt(): void
    {
        self::assertSame('', Frame::reopen([], 'Cookies', false));
        self::assertSame([], Frame::vars([]));
        $html = Frame::reopen(['cookie_button' => ['position' => 'bottom_right', 'show' => 'text']], 'Cookies "do" site', false);
        self::assertSame('<button type="button" class="reabrir-cookies reabrir-direita" data-abrir-consentimento hidden>Cookies &quot;do&quot; site</button>', $html);
        $html = Frame::reopen(['cookie_button' => ['position' => 'bottom_right', 'show' => 'text', 'label' => 'Rever <cookies>', 'background' => 'transparent', 'with_bottom_bar' => 'other_side', 'other_buttons' => 'keep']], 'Cookies', false);
        self::assertSame('<button type="button" class="reabrir-cookies reabrir-direita reabrir-transparente" data-abrir-consentimento data-com-barra="outro-lado" data-outros="manter" hidden>Rever &lt;cookies&gt;</button>', $html);
    }

    /** O que ninguém escolheu não vai para o tema, nem quando a tela do painel manda todos os campos. */
    public function testTheButtonKeepsOnlyWhatIsNotTheDefault(): void
    {
        $problems = [];
        self::assertSame([], Frame::kept(Frame::button(Frame::BUTTON, ['label' => '  ', 'with_bottom_bar' => 'rise', 'other_buttons' => 'hide'], $problems)));
        $b = Frame::kept(Frame::button(Frame::BUTTON, ['position' => 'bottom_left', 'label' => " Rever \n cookies\u{200B} "], $problems));
        self::assertSame(['Rever cookies', []], [$b['label'], $problems]);
        self::assertSame([], array_intersect_key($b, ['with_bottom_bar' => 1, 'other_buttons' => 1]));
        self::assertSame(['label' => 'Rever cookies'], array_intersect_key(Frame::kept(['label' => 'Rever cookies'] + Frame::BUTTON), ['label' => 1]), 'no rodapé o texto também vale');
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function wrongButtons(): iterable
    {
        yield 'não é um objeto' => ['bottom_left', 'cookie_button'];
        yield 'opção desconhecida' => [['colour' => 'x'], 'cookie_button.colour'];
        yield 'lugar' => [['position' => 'top_left'], 'cookie_button.position'];
        yield 'medida em texto' => [['offset_bottom' => '20'], 'cookie_button.offset_bottom'];
        yield 'medida grande demais' => [['offset_side' => 101], 'cookie_button.offset_side'];
        yield 'texto comprido demais' => [['label' => str_repeat('a', 61)], 'cookie_button.label'];
        yield 'texto que não é texto' => [['label' => ['a']], 'cookie_button.label'];
        yield 'com uma barra embaixo' => [['with_bottom_bar' => 'hide'], 'cookie_button.with_bottom_bar'];
        yield 'os outros botões' => [['other_buttons' => true], 'cookie_button.other_buttons'];
        yield 'cor com código' => [['background' => 'red;}body{'], 'cookie_button.background'];
    }

    #[DataProvider('wrongButtons')]
    public function testTheButtonComesFromAClosedList(mixed $in, string $field): void
    {
        $problems = [];
        Frame::button(Frame::BUTTON, $in, $problems);
        self::assertSame([$field], array_column($problems, 'field'), json_encode($problems) ?: '');
    }
}
