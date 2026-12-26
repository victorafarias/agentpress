<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Media\FontFile;
use AgentPress\Media\ImageTools;
use AgentPress\Media\OriginalFile;
use AgentPress\Media\SvgCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Guardar o original não é guardar qualquer coisa: a imagem fica igual, e só ela fica. */
final class OriginalFileTest extends TestCase
{
    private const SECRET = 'LATITUDE-22.68-SEGREDO';

    private static function draw(string $kind): string
    {
        $im = imagecreatetruecolor(64, 40);
        self::assertNotFalse($im);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        for ($i = 0; $i < 64; ++$i) {
            imageline($im, $i, 0, $i, 40, (int) imagecolorallocatealpha($im, $i * 4, 90, 255 - $i * 4, $i));
        }
        ob_start();
        match ($kind) {
            'png' => imagepng($im),
            'jpeg' => imagejpeg($im, null, 92),
            'webp' => imagewebp($im, null, 90),
            default => imagegif($im),
        };

        return (string) ob_get_clean();
    }

    /** @return iterable<string, array{string, string, string}> arquivo sujo, tipo e o limpo que ele deve virar */
    public static function dirty(): iterable
    {
        $png = self::draw('png');
        $chunk = pack('N', strlen(self::SECRET)) . 'tEXt' . self::SECRET . hash('crc32b', 'tEXt' . self::SECRET, true);
        yield 'PNG com texto e código no fim' => [substr($png, 0, 33) . $chunk . substr($png, 33) . '<?php echo 1;', 'image/png', $png];
        $jpeg = self::draw('jpeg');
        $jpegClean = (string) preg_replace('/\xFF\xFE\x00.[^\xFF]*(?=\xFF)/s', '', $jpeg, 1);
        $part = static fn (string $mark, string $data): string => "\xFF" . $mark . pack('n', strlen($data) + 2) . $data;
        yield 'JPEG com localização, comentário e código no fim' => ["\xFF\xD8" . $part("\xE1", "Exif\0\0" . self::SECRET) . $part("\xFE", self::SECRET) . substr($jpeg, 2) . '<?php echo 1;', 'image/jpeg', $jpegClean];
        $webp = self::draw('webp');
        $body = substr($webp, 12) . 'EXIF' . pack('V', strlen(self::SECRET)) . self::SECRET . (strlen(self::SECRET) % 2 === 1 ? "\0" : '');
        yield 'WebP com ficha de câmera e código no fim' => ['RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body . '<?php echo 1;', 'image/webp', $webp];
        $gif = self::draw('gif');
        yield 'GIF com comentário e código no fim' => [substr($gif, 0, -1) . "!\xFE" . chr(strlen(self::SECRET)) . self::SECRET . "\0;" . '<?php echo 1;', 'image/gif', $gif];
    }

    #[DataProvider('dirty')]
    public function testOnlyThePictureStays(string $bytes, string $mime, string $clean): void
    {
        $r = OriginalFile::keep($bytes, $mime);
        self::assertNotNull($r);
        self::assertSame(bin2hex($clean), bin2hex($r['bytes']), 'os bytes da imagem são os mesmos');
        self::assertStringNotContainsString('SEGREDO', $r['bytes']);
        self::assertStringNotContainsString('<?php', $r['bytes']);
        self::assertSame([64, 40, $mime], [$r['width'], $r['height'], $r['mime']]);
        self::assertSame($r['bytes'], OriginalFile::keep($r['bytes'], $mime)['bytes'] ?? '', 'limpar de novo não muda nada');
    }

    #[DataProvider('dirty')]
    public function testABrokenFileIsRefused(string $bytes, string $mime, string $clean): void
    {
        self::assertNull(OriginalFile::keep(substr($clean, 0, (int) (strlen($clean) * 0.6)), $mime));
        self::assertNull(OriginalFile::keep('<?php echo 1;', $mime));
    }

    public function testAPhotoTakenSidewaysStillStandsUp(): void
    {
        $jpeg = self::draw('jpeg');
        $exif = "Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0" . self::SECRET;
        $r = OriginalFile::keep("\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2), 'image/jpeg');
        self::assertNotNull($r);
        self::assertSame(6, ImageTools::orientation($r['bytes']));
        self::assertSame([40, 64], [$r['width'], $r['height']], 'largura e altura de como ela aparece');
        self::assertStringNotContainsString('SEGREDO', $r['bytes']);
    }

    public function testAnimationIsRecognizedAndKeptWhole(): void
    {
        $gif = self::draw('gif');
        $table = 13 + 3 * 2 ** ((ord($gif[10]) & 7) + 1);
        $frame = substr($gif, $table, -1);
        $two = substr($gif, 0, $table) . "!\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0" . $frame . $frame . ';';
        self::assertFalse(OriginalFile::animated($gif, 'image/gif'));
        self::assertTrue(OriginalFile::animated($two, 'image/gif'));
        self::assertSame(bin2hex($two), bin2hex(OriginalFile::keep($two, 'image/gif')['bytes'] ?? ''));
    }

    public function testTwoDrawingsThatDifferOnlyInTheStyleStayDifferent(): void
    {
        $svg = static fn (string $color): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><style>/* x */ .a, .b{fill:' . $color . ';stroke:none} @media (x){.a{fill:#000}} rect{opacity:.5}</style><path class="a z" d="M0 0h5v5z"/><rect style="fill:' . $color . '!important; background:url(https://fora.example/x)" width="2" height="2"/></svg>';
        $red = (string) SvgCleaner::clean($svg('#ff0000'));
        self::assertNotSame($red, SvgCleaner::clean($svg('#0000ff')));
        self::assertStringContainsString('<path d="M0 0h5v5z" fill="#ff0000" stroke="none"/>', $red);
        self::assertStringContainsString('opacity=".5" fill="#ff0000"', $red);
        foreach (['style', 'class', 'fora.example', '#000'] as $gone) {
            self::assertStringNotContainsString($gone, $red);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'endereço de fora no estilo' => ['<style>.a{fill:url(https://fora.example/#x)}</style><path class="a" d="M0 0"/>'];
        yield 'importação' => ['<style>@import url(https://fora.example/x.css);.a{fill:red}</style><path class="a" d="M0 0"/>'];
        yield 'escape de CSS' => ['<style>.a{fill:\75rl(https://fora.example/x)}</style><path class="a" d="M0 0"/>'];
        yield 'script por atributo' => ['<path d="M0 0" onclick="alert(1)" style="fill:javascript:alert(1)"/>'];
        yield 'animação que troca um link' => ['<a href="#x"><animate attributeName="href" values="javascript:alert(1)"/><path d="M0 0"/></a>'];
        yield 'uso de arquivo de fora' => ['<use href="https://fora.example/x.svg#a"/><path d="M0 0"/>'];
        yield 'HTML dentro do desenho' => ['<foreignObject><img src="x" onerror="alert(1)"/></foreignObject><path d="M0 0"/>'];
    }

    #[DataProvider('hostile')]
    public function testNothingButADrawingComesOut(string $inside): void
    {
        $out = (string) SvgCleaner::clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">' . $inside . '</svg>');
        self::assertStringContainsString('<path', $out);
        self::assertDoesNotMatchRegularExpression('/fora\.example|alert|javascript|onclick|onerror|foreignObject|animate|import|<img/i', $out);
    }

    public function testFontsAreKnownByTheContent(): void
    {
        $dir = dirname(__DIR__, 2) . '/node_modules/@fontsource-variable/inter/files/';
        if (!is_file($dir . 'inter-latin-wght-normal.woff2')) {
            self::markTestSkipped('sem os pacotes de fonte');
        }
        $font = (string) file_get_contents($dir . 'inter-latin-wght-normal.woff2');
        self::assertSame('woff2', FontFile::kind($font));
        self::assertNull(FontFile::kind($font . '<?php echo 1;'), 'nada pode vir colado no fim');
        self::assertNull(FontFile::kind(substr($font, 0, 500)));
        self::assertNull(FontFile::kind("\0\1\0\0\0\x0a" . str_repeat("\xff", 400)));
        self::assertNull(FontFile::kind('wOF2' . str_repeat('A', 100)));
    }
}
