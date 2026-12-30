<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Theme\CssScope;
use AgentPress\Theme\Frame;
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

    public function testTheButtonIsDrawnOnlyWhenTheThemeFixesIt(): void
    {
        self::assertSame('', Frame::reopen([], 'Cookies', false));
        self::assertSame([], Frame::vars([]));
        $html = Frame::reopen(['cookie_button' => ['position' => 'bottom_right', 'show' => 'text']], 'Cookies "do" site', false);
        self::assertSame('<button type="button" class="reabrir-cookies reabrir-direita" data-abrir-consentimento hidden>Cookies &quot;do&quot; site</button>', $html);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function wrongButtons(): iterable
    {
        yield 'não é um objeto' => ['bottom_left', 'cookie_button'];
        yield 'opção desconhecida' => [['colour' => 'x'], 'cookie_button.colour'];
        yield 'lugar' => [['position' => 'top_left'], 'cookie_button.position'];
        yield 'medida em texto' => [['offset_bottom' => '20'], 'cookie_button.offset_bottom'];
        yield 'medida grande demais' => [['offset_side' => 101], 'cookie_button.offset_side'];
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
