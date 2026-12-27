<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\Color;
use AgentPress\Theme\CssScope;
use AgentPress\Theme\Sandbox;
use AgentPress\Theme\TemplateError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/** Tema, Twig restrito, componentes e modelos. */
final class AppearanceTest extends IntegrationTestCase
{
    private function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Aparência']), 'changeset_id');
    }

    public function testUnreadableColorsAreRefusedWithAnAlternativeThatPasses(): void
    {
        $cs = $this->open();
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['background' => '#ffffff', 'surface' => '#f4f4f4', 'text_soft' => '#bbbbbb']]);
        self::assertSame('low_contrast', Data::str($o->data, 'error.code'));
        $near = Data::str($o->data, 'error.details.pairs.0.nearest_that_passes');
        self::assertGreaterThanOrEqual(4.5, Color::contrast($near, '#ffffff'));
        self::assertGreaterThanOrEqual(4.5, Color::contrast($near, '#f4f4f4'));
        self::assertStringContainsString($near, Data::str($o->data, 'error.next'));
        $r = self::$site->ok('theme_update', ['changeset_id' => $cs, 'color' => ['background' => '#ffffff', 'surface' => '#f4f4f4', 'text_soft' => $near]]);
        self::assertSame($near, Data::str($r, 'theme.color.text_soft'));
        self::assertSame('invalid_theme', Data::str(self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['background' => 'red'], 'type' => ['body' => 'Comic Sans']])->data, 'error.code'));
    }

    /** @return iterable<string, array{string}> */
    public static function attacks(): iterable
    {
        yield 'chamada de função PHP por filtro' => ["{{ ['id']|map('system')|join }}"];
        yield 'filtro com função' => ["{{ ['id']|filter('system')|join }}"];
        yield 'reduce' => ["{{ [1, 2]|reduce('system') }}"];
        yield 'sort com função' => ["{{ ['id', 'x']|sort('system')|join }}"];
        yield 'função arrow' => ['{{ [1]|sort((a, b) => a <=> b)|join }}'];
        yield 'ambiente do Twig' => ['{{ _self.env.registerUndefinedFilterCallback("system") }}'];
        yield 'self' => ['{{ _self }}{{ _context|keys|join }}{% include "x" %}'];
        yield 'include' => ['{% include "/etc/passwd" %}'];
        yield 'include função' => ['{{ include("/etc/passwd") }}'];
        yield 'source' => ['{{ source("/etc/passwd") }}'];
        yield 'extends' => ['{% extends "layout" %}'];
        yield 'import' => ['{% import "x" as m %}'];
        yield 'macro' => ['{% macro x() %}{{ _self.x() }}{% endmacro %}{{ _self.x() }}'];
        yield 'embed' => ['{% embed "x" %}{% endembed %}'];
        yield 'bloco' => ['{% block a %}{% endblock %}'];
        yield 'constante' => ['{{ constant("PHP_VERSION") }}'];
        yield 'constante de objeto' => ['{{ constant("class", site) }}'];
        yield 'dump' => ['{{ dump() }}'];
        yield 'raw' => ['{{ "<script>"|raw }}'];
        yield 'autoescape' => ['{% autoescape false %}{{ "<b>" }}{% endautoescape %}'];
        yield 'sandbox' => ['{% sandbox %}{% include "x" %}{% endsandbox %}'];
        yield 'template_from_string' => ['{{ include(template_from_string("x")) }}'];
        yield 'attribute' => ['{{ attribute(site, "x") }}'];
        yield 'expressão regular' => ['{{ "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa!" matches "/^(a+)+$/" }}'];
        yield 'laço longo' => ['{% for i in 1..100000000 %}x{% endfor %}'];
        yield 'laços aninhados' => ['{% for a in 1..1000 %}{% for b in 1..1000 %}{% for c in 1..1000 %}{% set z = a * b * c %}{% endfor %}{% endfor %}{% endfor %}'];
        yield 'laços com range()' => ['{% for a in range(1, 100000000) %}{% endfor %}'];
        yield 'dobrar texto' => ["{% set s = 'aaaaaaaaaa' %}{% for i in 1..60 %}{% set s = s ~ s %}{% endfor %}{{ s|length }}"];
        yield 'dobrar por join' => ["{% set s = 'aaaaaaaaaa' %}{% for i in 1..60 %}{% set s = [s, s]|join %}{% endfor %}{{ s|length }}"];
        yield 'dobrar por replace' => ["{% set s = 'a' %}{% for i in 1..60 %}{% set s = s|replace({'a': 'aaaaaaaa'}) %}{% endfor %}{{ s|length }}"];
        yield 'dobrar lista' => ['{% set s = [1, 2, 3] %}{% for i in 1..60 %}{% set s = s|merge(s) %}{% endfor %}{{ s|length }}'];
        yield 'interpolação' => ["{% set s = 'aaaaaaaaaa' %}{% for i in 1..60 %}{% set s = \"#{s}#{s}\" %}{% endfor %}{{ s|length }}"];
        yield 'captura' => ["{% set s = 'aaaaaaaaaa' %}{% for i in 1..60 %}{% set s %}{{ s }}{{ s }}{% endset %}{% endfor %}{{ s|length }}"];
        yield 'saída enorme' => ['{% for i in 1..9000 %}' . str_repeat('x', 400) . '{% endfor %}'];
        yield 'divisão por zero' => ['{{ 1 / 0 }}'];
    }

    #[DataProvider('attacks')]
    #[Group('relogio')]
    public function testMaliciousTemplatesFailWithoutBringingDownThePage(string $twig): void
    {
        $s = self::$site->get(Sandbox::class);
        $start = microtime(true);
        $memory = memory_get_usage();
        try {
            Sandbox::size($twig);
            $s->compile($twig);
            $out = $s->render($twig, ['site' => ['name' => 'Casa'], 'props' => []]);
            self::fail('Deveria falhar. Saída: ' . substr($out, 0, 200));
        } catch (TemplateError $e) {
            self::assertNotSame('', $e->getMessage());
        }
        self::assertLessThan(3.0, microtime(true) - $start, 'tempo');
        self::assertLessThan(80_000_000, memory_get_usage() - $memory, 'memória');
    }

    public function testOutputIsAlwaysEscaped(): void
    {
        $s = self::$site->get(Sandbox::class);
        self::assertSame('&lt;script&gt;', $s->render('{{ props.x }}', ['props' => ['x' => '<script>']]));
        self::assertStringNotContainsString('<script', $s->render('{{ rich(props.x) }}', ['props' => ['x' => '<p>a<script>alert(1)</script></p>']]));
        self::assertStringNotContainsString('javascript', $s->render('<a href="{{ link(props.x) }}">', ['props' => ['x' => 'javascript:alert(1)']]));
        // Expressão absurdamente aninhada: funciona ou é recusada, mas o processo continua.
        try {
            self::assertSame('1', $s->render('{{ ' . str_repeat('(', 4000) . '1' . str_repeat(')', 4000) . ' }}', []));
        } catch (TemplateError) {
            self::addToAssertionCount(1);
        }
    }

    public function testABrokenComponentDoesNotTakeThePageDown(): void
    {
        $cs = $this->open();
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/tabela', 'label' => 'Tabela', 'schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'maximum' => 1000000]]], 'template' => '<div>{% for i in 1..props.n %}<i>{{ i }}</i>{% endfor %}</div>', 'example' => ['n' => 3]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Com defeito', 'blocks' => [['component' => 'site/tabela', 'props' => ['n' => 900000]], ['component' => 'core/text', 'props' => ['html' => '<p>Continua aqui.</p>']]]]);
        $p = self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/com-defeito']);
        $b = (new Browser(self::$site))->get(Data::str($p, 'url'));
        self::assertStringContainsString('site/tabela', $b->text(), 'a prévia diz qual bloco falhou');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/com-defeito');
        self::assertSame(200, $b->status());
        self::assertStringContainsString('Continua aqui.', $b->text());
        self::assertStringNotContainsString('site/tabela', $b->text());
    }

    /** @return iterable<string, array{string}> */
    public static function scripts(): iterable
    {
        yield 'script' => ['<div><script>alert(1)</script></div>'];
        yield 'script com espaço' => ["<div>< script >alert(1)</script></div><script\n>1</script>"];
        yield 'evento' => ['<img src="x" onerror="alert(1)">'];
        yield 'evento com barra' => ['<svg/onload=alert(1)>'];
        yield 'iframe' => ['<iframe src="https://mal.example"></iframe>'];
        yield 'base' => ['<base href="https://mal.example/">'];
        yield 'meta' => ['<meta http-equiv="refresh" content="0;url=https://mal.example">'];
        yield 'estilo embutido' => ['<p style="position:fixed">x</p>'];
        yield 'javascript:' => ['<a href="javascript:alert(1)">x</a>'];
    }

    #[DataProvider('scripts')]
    public function testComponentWithScriptIsRefused(string $twig): void
    {
        $o = self::$site->call('component_save', ['changeset_id' => $this->open(), 'handle' => 'site/teste', 'template' => $twig, 'example' => []]);
        self::assertSame('invalid_component', Data::str($o->data, 'error.code'));
        self::assertStringContainsString('template', Data::str($o->data, 'error.details.problems.0.field'));
    }

    public function testAComponentCanListThings(): void
    {
        $schema = ['type' => 'object', 'properties' => ['days' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['day' => ['type' => 'string']]]]]];
        $r = self::$site->ok('component_save', ['changeset_id' => $this->open(), 'handle' => 'site/horas', 'schema' => $schema, 'template' => '<dl>{% for d in props.days %}<div>{{ d.day }}</div>{% endfor %}</dl>', 'example' => ['days' => [['day' => 'Seg']]]]);
        self::assertStringContainsString('<div ' . CssScope::mark('site-horas') . '>Seg</div>', Data::str($r, 'example_html'));
    }

    public function testThePublicPageOnlyRunsScriptsFromItsOwnFiles(): void
    {
        $csp = (new Browser(self::$site))->get('/nada-aqui')->header('Content-Security-Policy');
        self::assertMatchesRegularExpression('#script-src https?://casa\.example/assets/#', $csp, $csp);
        self::assertStringNotContainsString('unsafe', $csp);
        foreach (["default-src 'none'", "base-uri 'none'", "form-action 'self'", "frame-ancestors 'self'"] as $d) {
            self::assertStringContainsString($d, $csp);
        }
    }

    public function testComponentStyleDoesNotLeak(): void
    {
        $css = CssScope::compile('p, .cartao > h2:hover { color: red } @media (min-width: 10px) { a { color: blue } } :scope { margin: 0 } @keyframes gira { to { opacity: 0 } } i { animation: gira 1s }', 'site-x');
        preg_match_all('/(?:^|[}{;])\s*([^{}@;]+)\{/', $css, $m);
        foreach ($m[1] as $list) {
            foreach (explode(',', $list) as $sel) {
                $sel = trim($sel);
                if ($sel !== '' && !in_array($sel, ['to', 'from'], true) && !str_ends_with($sel, '%')) {
                    self::assertTrue(str_contains($sel, 'k-site-x') || str_contains($sel, '[' . CssScope::mark('site-x') . ']'), $sel . ': ' . $css);
                }
            }
        }
        self::assertStringContainsString('k-site-x-gira', $css);
        foreach (['@import url(x.css);', 'p { position: fixed }', 'p { background: url(https://mal.example/x.png) }', 'p { color: red } </style><script>', '@font-face { src: url(x) }'] as $bad) {
            try {
                CssScope::compile($bad, 'x');
                self::fail('Deveria recusar: ' . $bad);
            } catch (TemplateError) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTwoComponentsWithTheSameClassKeepTheirOwnStyle(): void
    {
        $cs = $this->open();
        foreach (['um' => '#112233', 'dois' => '#445566'] as $n => $color) {
            self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => "site/caixa-$n", 'template' => '<p class="caixa">{{ props.t }}</p>', 'css' => ".caixa { color: $color }", 'schema' => ['type' => 'object', 'properties' => ['t' => ['type' => 'string']]], 'example' => ['t' => $n]]);
        }
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Caixas', 'blocks' => [['component' => 'site/caixa-um', 'props' => ['t' => 'A']], ['component' => 'site/caixa-dois', 'props' => ['t' => 'B']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/caixas');
        [$um, $dois] = array_map(CssScope::mark(...), ['site-caixa-um', 'site-caixa-dois']);
        self::assertMatchesRegularExpression('/^data-k-[0-9a-f]{8}$/D', $um, 'curta: ela se repete em cada elemento da página');
        self::assertStringContainsString($um . ' class="caixa"', $b->body());
        self::assertSame(1, preg_match('#href="/media/(_estilo/[0-9a-f]+\.css)"#', $b->body(), $m));
        $css = (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
        self::assertMatchesRegularExpression('/\.caixa\[' . $um . '\][^{]*\{color:\s?#112233/', $css);
        self::assertMatchesRegularExpression('/\.caixa\[' . $dois . '\][^{]*\{color:\s?#445566/', $css);
    }

    public function testTemplatesForOneTypeAndBackToTheBase(): void
    {
        $cs = $this->open();
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'obra', 'label' => 'Obra', 'label_plural' => 'Obras', 'fields' => [['name' => 'ano', 'type' => 'number']]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'obra', 'title' => 'Ponte', 'fields' => ['ano' => 1990]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = new Browser(self::$site);
        self::assertStringContainsString('1990', $b->get('/obras/ponte')->text(), 'página de item sem configurar nada');
        self::assertStringContainsString('Ponte', $b->get('/obras')->text(), 'página de lista sem configurar nada');
        $cs = $this->open();
        self::assertSame('invalid_template', Data::str(self::$site->call('template_save', ['changeset_id' => $cs, 'name' => 'entry:obra', 'template' => '<p>sem lugar para o texto</p>'])->data, 'error.code'));
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'entry:obra', 'template' => '<article class="ficha"><h1>{{ entry.title }}</h1><p>Feita em {{ entry.fields.ano }}</p>{{ content() }}</article>', 'css' => '.ficha { border: 1px solid }']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('Feita em 1990', $b->get('/obras/ponte')->text());
        $cs2 = $this->open();
        self::$site->ok('template_save', ['changeset_id' => $cs2, 'name' => 'entry:obra', 'reset' => true]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs2]);
        self::assertStringNotContainsString('Feita em', $b->get('/obras/ponte')->text());
    }

    public function testEveryCoreComponentRendersItsExample(): void
    {
        foreach (Data::maps(self::$site->ok('component_list'), 'components') as $c) {
            $h = Data::str($c, 'component');
            if (in_array($h, ['core/form', 'core/login', 'core/listing'], true)) {
                continue;
            }
            $d = self::$site->ok('component_get', ['component' => $h, 'source' => true]);
            $r = self::$site->get(\AgentPress\Theme\Renderer::class);
            $r->begin(new \AgentPress\Theme\PageState(null, null, true));
            $html = $r->preview($h, Data::map(self::$site->get(\AgentPress\Theme\Components::class)->find($h) ?? [], 'example'));
            self::assertStringNotContainsString('style=', $html, $h);
            self::assertNotSame('', trim(strip_tags($html, '<img><iframe>')), $h);
        }
    }
}
