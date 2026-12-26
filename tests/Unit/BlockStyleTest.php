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
        yield 'foto e fundo juntos' => [['background' => 'surface', 'background_image' => ['media' => 'x']], 'background'];
        yield 'foto sem imagem' => [['background_image' => ['overlay' => ['opacity' => 80]]], 'background_image.media'];
        yield 'foto com endereço' => [['background_image' => ['media' => 'x', 'url' => 'https://fora.example/x.png']], 'background_image.url'];
        yield 'foto com cor de código' => [['background_image' => ['media' => 'x', 'overlay' => ['color' => 'red;}']]], 'background_image.overlay.color'];
        yield 'foto quase sem cor por cima' => [['background_image' => ['media' => 'x', 'overlay' => ['color' => '#000000', 'opacity' => 10]]], 'background_image.overlay.opacity'];
        yield 'foto por tela' => [['phone' => ['background_image' => ['media' => 'x']]], 'phone.background_image'];
        yield 'desfoque fora da barra do topo' => [['backdrop_blur' => 'medium'], 'backdrop_blur'];
        yield 'desfoque com degradê' => [['position' => 'top_bar', 'backdrop_blur' => 'medium', 'background' => ['from' => '#ffffff', 'to' => '#eeeeee']], 'backdrop_blur'];
        yield 'aparecer depois sem flutuar' => [['appear' => 'after_first'], 'appear'];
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

    /** Sobre uma foto, que pode ter qualquer cor, o texto precisa ser lido com o que estiver por trás. */
    public function testTextOverAPhotoIsReadable(): void
    {
        foreach (['#000000', '#052b04', 'primary', ['from' => '#000000', 'to' => '#1b2a1b', 'angle' => 90]] as $color) {
            $opacity = 0;
            for ($o = 0; $o <= 100; $o += 5) {
                [$style, $bad] = self::read(['background_image' => ['media' => 'foto', 'overlay' => ['color' => $color, 'opacity' => $o]]]);
                if ($bad === []) {
                    $opacity = $o;
                    break;
                }
            }
            self::assertGreaterThan(30, $opacity, 'uma cor quase transparente é recusada');
            $css = BlockStyle::css($style, self::COLORS, ['foto' => ['url' => '/media/foto.webp', 'small' => '/media/foto-p.webp', 'focus' => '30% 40%']]);
            self::assertMatchesRegularExpression('#background:linear-gradient\([^;]+url\("/media/foto\.webp"\) 30% 40%/cover no-repeat,\#[0-9a-f]{6};#', $css);
            self::assertStringContainsString('url("/media/foto-p.webp")', $css, 'o celular baixa a menor');
            self::assertSame(1, preg_match('/--texto:(#[0-9a-f]{6})/', $css, $text));
            self::assertSame(1, preg_match('/rgb\((\d+) (\d+) (\d+) \/ ([\d.]+)\)/', $css, $m));
            foreach ([0, 255] as $behind) {
                $seen = sprintf('#%02x%02x%02x', ...array_map(static fn (string $v): int => (int) round((int) $v * (float) $m[4] + $behind * (1 - (float) $m[4])), [$m[1], $m[2], $m[3]]));
                self::assertGreaterThanOrEqual(4.4, Color::contrast($text[1], $seen));
            }
        }
        // Se a imagem saiu da biblioteca, fica a cor.
        $css = BlockStyle::css(self::read(['background_image' => ['media' => 'foto']])[0], self::COLORS);
        self::assertStringNotContainsString('url(', $css);
        self::assertStringContainsString('background:#000000;', $css);
    }

    public function testBlurKeepsASolidBarWhereItDoesNotWork(): void
    {
        [$style, $bad] = self::read(['position' => 'top_bar', 'backdrop_blur' => 'medium']);
        self::assertSame([], $bad);
        $css = BlockStyle::css($style, self::COLORS);
        self::assertStringContainsString('background:' . self::COLORS['background'] . ';', $css);
        self::assertMatchesRegularExpression('/@supports \(backdrop-filter:blur\(1px\)\)[^{]*\{@media not \(prefers-reduced-transparency: reduce\)\{[^{]+\{background:rgb\([^)]+\);-webkit-backdrop-filter:blur\(12px\);backdrop-filter:blur\(12px\);/', $css);
    }

    /** Com a cor de link separada, o botão mantém a dele em um fundo claro e o link continua legível. */
    public function testButtonAndLinkFollowTheirOwnRules(): void
    {
        $colors = ['background' => '#ffffff', 'surface' => '#f4f6f4', 'text' => '#101510', 'primary' => '#23f91f', 'on_primary' => '#052b04', 'link' => '#0d7a12'] + self::COLORS;
        $css = BlockStyle::css(['background' => 'surface'], $colors);
        self::assertStringContainsString('--destaque:#23f91f;--sobre-destaque:#052b04;--link:#0d7a12;', $css);
        $css = BlockStyle::css(['background' => '#052b04'], $colors);
        self::assertMatchesRegularExpression('/--destaque:#23f91f;--sobre-destaque:#052b04;--link:(#[0-9a-f]{6});/', $css);
        self::assertStringNotContainsString('--link:#0d7a12', $css, 'sobre o fundo escuro o link usa a cor do texto');
        unset($colors['link']);
        $css = BlockStyle::css(['background' => 'surface'], $colors);
        self::assertStringNotContainsString('--destaque:#23f91f', $css, 'sem a cor de link, vale a regra de antes');
    }
}
