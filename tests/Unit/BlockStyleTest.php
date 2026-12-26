<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Theme\BlockStyle;
use AgentPress\Theme\Color;
use AgentPress\Theme\Themes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O estilo de um bloco sai de uma lista fechada: nada do que chega vira CSS sem conferência. */
final class BlockStyleTest extends TestCase
{
    private const COLORS = Themes::DEFAULT['color'];

    /**
     * @param array<string, mixed> $in
     *
     * @return array{array<string, mixed>, array<string, string>}
     */
    private static function read(array $in): array
    {
        $bad = [];
        $out = BlockStyle::read($in, self::COLORS, static function (string $field, string $why) use (&$bad): void {
            $bad[$field] = $why;
        });

        return [$out, $bad];
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refused(): iterable
    {
        yield 'opção que não existe' => [['filter' => 'blur(3px)'], 'filter'];
        yield 'valor fora da lista' => [['padding' => '10px;position:fixed'], 'padding'];
        yield 'cor com código' => [['background' => 'red;}body{display:none'], 'background'];
        yield 'cor com endereço' => [['background' => 'url(https://fora.example/x.png)'], 'background'];
        yield 'degradê com chave a mais' => [['background' => ['from' => '#ffffff', 'to' => '#eeeeee', 'image' => 'x']], 'background'];
        yield 'degradê com ângulo impossível' => [['background' => ['from' => '#ffffff', 'to' => '#eeeeee', 'angle' => 999]], 'background'];
        yield 'degradê de preto a branco' => [['background' => ['from' => '#000000', 'to' => '#ffffff']], 'background'];
        yield 'texto ilegível' => [['background' => '#ffffff', 'text' => '#eeeeee'], 'text'];
        yield 'texto sem fundo' => [['text' => '#000000'], 'text'];
        yield 'escondido em toda tela' => [['hide_on' => ['phone', 'tablet', 'desktop']], 'hide_on'];
        yield 'canto sem estar solto' => [['corner' => 'bottom'], 'corner'];
        yield 'solto só no celular' => [['phone' => ['position' => 'floating']], 'phone.position'];
        yield 'cor por tela' => [['tablet' => ['background' => '#ffffff']], 'tablet.background'];
        yield 'valor por tela fora da lista' => [['phone' => ['padding' => '1px']], 'phone.padding'];
    }

    /** @param array<string, mixed> $in */
    #[DataProvider('refused')]
    public function testOnlyTheListGoesIn(array $in, string $field): void
    {
        [$out, $bad] = self::read($in);
        self::assertSame([$field], array_keys($bad));
        self::assertStringNotContainsString('display:none', BlockStyle::css($out, self::COLORS));
    }

    public function testEmptyValuesAreTheDefault(): void
    {
        self::assertSame([[], []], self::read(['padding' => null, 'background' => '', 'hide_on' => [], 'phone' => []]));
    }

    /** Qualquer fundo aceito tem texto, links e botões legíveis, em todas as paradas do degradê. */
    public function testEveryAcceptedBackgroundStaysReadable(): void
    {
        $seen = 0;
        foreach (['#000000', '#7a7a7a', '#c0392b', '#2f5d45', '#ffd54a', '#ffffff', 'primary', 'accent', 'surface'] as $from) {
            foreach (['#111111', '#8899aa', '#ff0080', '#f4f4f4', 'background', 'text'] as $to) {
                foreach ([$from, ['from' => $from, 'to' => $to, 'angle' => 90]] as $background) {
                    [$out, $bad] = self::read(['background' => $background]);
                    if ($bad !== []) {
                        continue;
                    }
                    $css = BlockStyle::css($out, self::COLORS);
                    self::assertSame(1, preg_match('/--texto:(#[0-9a-f]{6});.*--destaque:(#[0-9a-f]{6});--sobre-destaque:(#[0-9a-f]{6})/', $css, $m), $css);
                    preg_match('/;background:(?:linear-gradient\(90deg, )?(#[0-9a-f]{6})(?:, (#[0-9a-f]{6}))?/', $css, $b);
                    foreach (array_filter(array_slice($b, 1)) as $stop) {
                        self::assertGreaterThanOrEqual(4.5, Color::contrast($m[1], $stop), $css);
                        self::assertGreaterThanOrEqual(4.5, Color::contrast($m[2], $stop), $css);
                    }
                    self::assertGreaterThanOrEqual(4.5, Color::contrast($m[2], $m[3]), $css);
                    ++$seen;
                }
            }
        }
        self::assertGreaterThan(50, $seen);
    }

    public function testFixedPositionNeverCoversTheScreen(): void
    {
        [$out, $bad] = self::read(['position' => 'floating', 'corner' => 'bottom_left', 'max_width' => 'xlarge', 'padding' => 'xlarge', 'phone' => ['max_width' => 'xlarge']]);
        self::assertSame([], $bad);
        $css = BlockStyle::css($out, self::COLORS);
        self::assertStringContainsString('position:fixed;z-index:30;', $css);
        self::assertStringContainsString('max-height:33vh;overflow:auto;', $css);
        self::assertStringContainsString('@media (max-height: 26rem), print{', $css, 'em tela baixa o bloco volta para o lugar');
        // A largura escolhida não pode passar por cima do limite do bloco solto.
        self::assertGreaterThan((int) strrpos($css, 'max-width:80rem'), (int) strrpos($css, 'max-width:min(24rem, 100vw - 2rem)'), $css);
        // Os avisos do sistema ficam por cima: o de cookies usa 50 e a prévia, 40.
        preg_match_all('/z-index:(\d+)/', $css . BlockStyle::css(['position' => 'top_bar'], self::COLORS), $z);
        self::assertLessThan(40, max(array_map(intval(...), $z[1])));
    }

    public function testSameStyleSameClass(): void
    {
        self::assertSame(BlockStyle::name(['padding' => 'small', 'border' => 'thin']), BlockStyle::name(['border' => 'thin', 'padding' => 'small']));
        self::assertNotSame(BlockStyle::name(['padding' => 'small']), BlockStyle::name(['padding' => 'large']));
    }
}
