<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Content\Diff;
use AgentPress\Content\LineDiff;
use PHPUnit\Framework\TestCase;

final class DiffTest extends TestCase
{
    /** Aplica como patch faz: confere cada linha de contexto e cada linha tirada antes de trocar. */
    public static function apply(string $before, string $diff): string
    {
        $x = preg_split('/(?<=\n)/', $before, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $at = 0;
        $lines = preg_split('/(?<=\n)/', $diff, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($lines as $n => $l) {
            if (preg_match('/^@@ -(\d+),(\d+) \+\d+,\d+ @@\n$/D', $l, $m) === 1) {
                for ($start = (int) $m[1] - ((int) $m[2] > 0 ? 1 : 0); $at < $start; ++$at) {
                    $out .= $x[$at];
                }
                continue;
            }
            if ($l[0] === '\\') {
                continue;
            }
            $text = substr($l, 1);
            $text = str_starts_with($lines[$n + 1] ?? '', '\\') ? substr($text, 0, -1) : $text;
            if ($l[0] !== '+') {
                self::assertSame($x[$at++], $text);
            }
            $out .= $l[0] === '-' ? '' : $text;
        }

        return $out . implode('', array_slice($x, $at));
    }

    public function testTheLineDiffGivesTheTextAfter(): void
    {
        foreach ([['', "a\nb\n"], ["a\nb\n", ''], ["a\nb", "a\nb\n"], ["a\nb\n", "a\nb"], ['a', 'b'], ["a\r\nb\r\n", "a\r\nc\r\n"], ["1\n2\n3\n", "3\n2\n1\n"], ["\n\n\n", "\n\n"], ["10\n10\n9\n", "9\n10\n10\n"], ["\\ x\n", "\\ y\n+\n-\n"]] as [$a, $b]) {
            self::assertSame($b, self::apply($a, LineDiff::unified($a, $b)), json_encode([$a, $b]) ?: '');
        }
        self::assertSame('', LineDiff::unified("a\n", "a\n"));
        self::assertSame("@@ -0,0 +1,2 @@\n+a\n+b\n\\ No newline at end of file\n", LineDiff::unified('', "a\nb"));
        self::assertSame("@@ -2,7 +2,7 @@\n 2\n 3\n 4\n-5\n+x\n 6\n 7\n 8\n", LineDiff::unified(implode("\n", range(1, 12)), str_replace('5', 'x', implode("\n", range(1, 12)))));
        // Sorteado, com sementes fixas: linhas que se repetem muito, que é onde a comparação erra.
        mt_srand(7);
        for ($n = 0; $n < 400; ++$n) {
            $make = static fn (): string => implode("\n", array_map(static fn (): string => str_repeat(chr(97 + mt_rand(0, $n % 9)), mt_rand(0, 2)), range(0, mt_rand(0, 40)))) . (mt_rand(0, 1) === 1 ? "\n" : '');
            [$a, $b] = [$make(), $make()];
            self::assertSame($b, self::apply($a, LineDiff::unified($a, $b, $n % 5)));
        }
    }

    public function testALongTextIsComparedQuickly(): void
    {
        $css = '';
        for ($i = 0; $i < 3000; ++$i) {
            $css .= ".r$i {\n  margin: 0;\n}\n";
        }
        $other = str_replace(['margin: 0', '.r1500 ', "}\n.r2000"], ['margin: 1px', '.novo ', "}\n\n.r2000"], $css);
        $t = microtime(true);
        self::assertSame($other, self::apply($css, LineDiff::unified($css, $other)));
        self::assertSame(str_repeat("x\n", 20_000), self::apply(str_repeat("y\n", 20_000), LineDiff::unified(str_repeat("y\n", 20_000), str_repeat("x\n", 20_000))));
        self::assertLessThan(5, microtime(true) - $t);
        self::assertLessThan(600, strlen(LineDiff::unified($css, str_replace('.r1500 ', '.novo ', $css))), 'só o que mudou, com três linhas em volta');
    }

    public function testTheShortFormShowsTheFirstDifference(): void
    {
        $css = str_repeat(".a { margin: 0; }\n", 500);
        self::assertSame([['field' => 'css', 'change' => 'changed', 'before' => '.preço { color: red; }', 'after' => '.preço { color: blue; }', 'line' => 501]], Diff::of(['css' => $css . '.preço { color: red; }'], ['css' => $css . '.preço { color: blue; }']));
        // Uma linha comprida mostra o que vem um pouco antes, sem partir uma letra com acento.
        $long = str_repeat('ação, ', 200);
        $d = Diff::of(['text' => $long . 'antes'], ['text' => $long . 'depois']);
        self::assertStringStartsWith('…', $d[0]['before'] ?? '');
        self::assertStringEndsWith('antes', $d[0]['before'] ?? '');
        self::assertStringEndsWith('depois', $d[0]['after'] ?? '');
        self::assertTrue(mb_check_encoding($d[0]['before'] . $d[0]['after'], 'UTF-8'));
        // Texto corrido sai sem as marcações, a não ser que só elas tenham mudado.
        self::assertSame([['field' => 'html', 'change' => 'changed', 'before' => 'Oi, casa', 'after' => 'Oi, mundo']], Diff::of(['html' => '<p>Oi, <b>casa</b></p>'], ['html' => '<p>Oi, <b>mundo</b></p>']));
        self::assertSame([['field' => 'html', 'change' => 'changed', 'before' => '<a href="/a">x</a>', 'after' => '<a href="/b">x</a>']], Diff::of(['html' => '<a href="/a">x</a>'], ['html' => '<a href="/b">x</a>']));
        self::assertSame([['field' => 'n', 'change' => 'changed', 'before' => 'true', 'after' => 'false'], ['field' => 'novo', 'change' => 'added', 'after' => '2']], Diff::of(['n' => true], ['n' => false, 'novo' => 2]));
        // Só espaços: colados, os dois lados ficariam iguais.
        $d = Diff::of(['css' => "a {\n  b: c;\n}"], ['css' => "a {\n    b: c;\n}"]);
        self::assertNotSame($d[0]['before'] ?? '', $d[0]['after'] ?? '');
        // Uma lista comprida que cresceu também mostra onde.
        $list = array_fill(0, 40, ['a' => 1]);
        self::assertStringContainsString('"fim"', $f = Diff::of(['l' => $list], ['l' => [...$list, 'fim']])[0]['after'] ?? '');
        self::assertStringStartsWith('…', $f);
    }
}
