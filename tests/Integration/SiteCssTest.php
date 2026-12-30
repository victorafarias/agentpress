<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** O CSS que o site escreve chega inteiro ao navegador, venha de qual lugar vier. */
final class SiteCssTest extends IntegrationTestCase
{
    /** Tudo que a compactação já trocou por engano: vírgula, espaços, sinais e o que parece comentário. */
    private const TEXTS = ['content: ", "' => '", "', 'content: "a b"' => '"a b"', 'content: "a  b"' => '"a  b"', 'content: " > "' => '" > "', 'content: "/* x */"' => '"/* x */"', "content: ' ; } '" => "' ; } '", 'font-family: "Minha Fonte"' => '"Minha Fonte"', 'background-image: url("/media/a , b.png")' => 'url("/media/a , b.png")'];

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'CSS', 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function css(string $path): string
    {
        $html = (new Browser(self::$site))->get($path)->body();
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m), $html);

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    /** Uma regra por texto, com uma classe que diz de onde veio. */
    private static function rules(string $from): string
    {
        $out = "/* de $from: não mexa em \"nada\" */\n";
        foreach (array_keys(self::TEXTS) as $i => $d) {
            $out .= ".$from-$i::before {\n  $d;\n}\n";
        }

        return $out;
    }

    public function testTextsInQuotesReachTheBrowserByteForByte(): void
    {
        $cs = self::open();
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/textos', 'label' => 'Textos', 'template' => '<p class="bloco-0">x</p>', 'css' => self::rules('bloco') . '.bloco-0[title="a  b, > c"] { color: var(--texto); }', 'schema' => ['type' => 'object', 'properties' => new \stdClass()], 'example' => []]);
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'page', 'template' => '<article class="miolo modelo-0">{{ content() }}</article>', 'css' => self::rules('modelo')]);
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'base_css' => self::rules('base'), 'custom_css' => self::rules('ajuste')]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Textos', 'path' => '/textos', 'blocks' => [['component' => 'site/textos', 'props' => []]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        $css = self::css('/textos');
        foreach (['bloco', 'modelo', 'base', 'ajuste'] as $from) {
            foreach (array_values(self::TEXTS) as $i => $text) {
                self::assertSame(1, preg_match('/\.' . $from . '-' . $i . '(?:\[|:not|:where)[^{]*\{[a-z-]+:(.*?);\}(?=[.@:\[]|$)/s', $css, $m), "$from-$i em $css");
                self::assertSame($text, $m[1], "$from-$i");
            }
        }
        self::assertStringContainsString('.bloco-0[title="a  b, > c"][data-k-', $css);
        self::assertStringNotContainsString('não mexa', $css, 'os comentários de verdade continuam fora');
        self::assertStringNotContainsString("\n", $css, 'e o resto continua compacto');
    }
}
