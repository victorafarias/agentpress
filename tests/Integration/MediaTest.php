<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Queue\Queue;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Arquivos: o tipo vem do conteúdo, a rede interna é inalcançável e o restrito não tem endereço público. */
final class MediaTest extends IntegrationTestCase
{
    private static function jpeg(int $w = 1800, int $h = 1200, string $extra = ''): string
    {
        $im = imagecreatetruecolor($w, $h);
        self::assertNotFalse($im);
        for ($i = 0; $i < 60; ++$i) {
            imagefilledellipse($im, mt_rand(0, $w), mt_rand(0, $h), 200, 200, (int) imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        ob_start();
        imagejpeg($im, null, 85);

        return ob_get_clean() . $extra;
    }

    private function add(string $bytes, string $name): string
    {
        try {
            return self::$site->get(MediaLibrary::class)->add($bytes, $name, 'Teste', '', null, self::$site->actor())->publicId;
        } catch (ToolError $e) {
            return $e->error;
        }
    }

    public function testDisguisedFilesAreRefused(): void
    {
        self::assertSame('media_type', $this->add("<?php system(\$_GET['c']);", 'foto.jpg'));
        self::assertSame('media_type', $this->add('<html><body><script>alert(1)</script></body></html>', 'foto.png'));
        self::assertSame('media_type', $this->add("MZ\x90\0\3\0\0\0\4\0\0\0\xff\xff\0\0" . str_repeat("\0", 200), 'foto.webp'));
        self::assertSame('media_unreadable', $this->add("\xFF\xD8\xFF\xE0\0\x10JFIF\0\1\1\0\0\1\0\1\0\0" . str_repeat('A', 300), 'foto.jpg'));
        self::assertSame('media_unreadable', $this->add("GIF89a\x01\x00\x01\x00<?php echo 1; ?>", 'foto.gif'));
    }

    /** Vídeo com fala precisa de legenda (WCAG 1.2.2): o arquivo entra na biblioteca e chega ao tocador. */
    public function testLibraryVideoCarriesCaptions(): void
    {
        $vtt = "WEBVTT\n\n00:00.000 --> 00:02.000\nBem-vindos à pousada.\n";
        $lib = self::$site->get(MediaLibrary::class);
        $m = $lib->find($this->add($vtt, 'boas-vindas.txt'));
        self::assertNotNull($m);
        self::assertSame(['text/vtt', $vtt], [$m->mime, $lib->read($m)]);
        self::assertStringEndsWith('.vtt', $m->path);
        self::assertSame('media_type', $this->add('Só um texto.', 'notas.vtt'));
        self::assertSame('media_type', $this->add("WEBVTT\n\xE7", 'latin1.vtt'), 'o tocador só lê UTF-8');

        $s = self::$site;
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Vídeo']), 'changeset_id');
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Boas-vindas', 'path' => '/video', 'blocks' => [['component' => 'core/video', 'props' => ['url' => '/media/2026/01/tour.mp4', 'title' => 'Boas-vindas', 'captions' => '/media/' . $m->path]]]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertMatchesRegularExpression('#<video [^>]*><track [^>]*kind="captions" src="[^"]*/media/' . preg_quote($m->path, '#') . '" srclang="[a-zA-Z-]+" default></video>#', (new Browser($s))->get('/video')->body());
    }

    public function testCodeHiddenInsideARealImageDoesNotSurvive(): void
    {
        $id = $this->add(self::jpeg(700, 500, '<?php system("id"); ?>'), 'foto.php.jpg');
        $lib = self::$site->get(MediaLibrary::class);
        $m = $lib->find($id);
        self::assertNotNull($m, $id);
        self::assertStringNotContainsString('<?php', (string) $lib->read($m));
        self::assertMatchesRegularExpression('#^\d{4}/\d{2}/foto-php-[0-9a-f]{8}\.(jpg|webp)$#', $m->path);
    }

    public function testSvgIsCleaned(): void
    {
        $id = $this->add('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" onload="alert(1)"><script>alert(1)</script><foreignObject><iframe src="x"/></foreignObject><a xlink:href="javascript:alert(1)"><rect width="10" height="10" fill="red"/></a><image href="https://mal.example/x.png"/></svg>', 'marca.svg');
        $lib = self::$site->get(MediaLibrary::class);
        $m = $lib->find($id);
        self::assertNotNull($m, $id);
        $svg = (string) $lib->read($m);
        foreach (['script', 'onload', 'foreignObject', 'javascript', 'mal.example'] as $bad) {
            self::assertStringNotContainsStringIgnoringCase($bad, $svg);
        }
        self::assertStringContainsString('<rect', $svg);
        self::assertSame('media_unreadable', $this->add('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>', 'x.svg'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function badUrls(): iterable
    {
        yield 'localhost' => ['https://localhost/x.jpg', 'private_address'];
        yield 'loopback' => ['https://127.0.0.1/x.jpg', 'private_address'];
        yield 'loopback decimal' => ['https://2130706433/x.jpg', 'private_address'];
        yield 'rede local' => ['https://192.168.0.10/x.jpg', 'private_address'];
        yield 'metadados da nuvem' => ['https://169.254.169.254/latest/meta-data/', 'private_address'];
        yield 'ipv6 local' => ['https://[::1]/x.jpg', 'private_address'];
        yield 'ipv4 dentro de ipv6' => ['https://[::ffff:10.0.0.1]/x.jpg', 'private_address'];
        yield 'nome interno' => ['https://' . gethostname() . '/x.jpg', 'private_address'];
        yield 'sem https' => ['http://example.com/x.jpg', 'invalid_url'];
        yield 'arquivo local' => ['file:///etc/passwd', 'invalid_url'];
        yield 'porta' => ['https://example.com:8443/x.jpg', 'invalid_url'];
        yield 'credencial' => ['https://a:b@example.com/x.jpg', 'invalid_url'];
    }

    #[DataProvider('badUrls')]
    public function testInternalAddressesAreNeverFetched(string $url, string $why): void
    {
        try {
            self::$site->get(SafeHttp::class)->get($url, 1000, 2);
            self::fail('Deveria recusar ' . $url);
        } catch (FetchError $e) {
            self::assertContains($e->why, [$why, 'invalid_url'], $url);
        }
        $o = self::$site->call('media_upload', ['url' => $url]);
        self::assertTrue($o->error);
        self::assertNotSame('', Data::str($o->data, 'error.next'));
    }

    public function testUploadByTemporaryLink(): void
    {
        $r = self::$site->ok('media_upload', ['file_name' => 'varanda.jpg', 'alt' => 'Varanda com rede']);
        $url = Data::str($r, 'upload_url');
        $b = new Browser(self::$site);
        self::assertSame(422, $b->send('PUT', $url)->status(), 'vazio não gasta o link');
        $b->send('PUT', $url, [], ['Content-Type' => 'image/jpeg'], false, self::jpeg());
        self::assertSame(201, $b->status(), $b->body());
        $id = Data::str($b->data(), 'media.id');
        self::assertSame('Varanda com rede', Data::str($b->data(), 'media.alt'));
        self::assertSame(410, $b->send('PUT', $url, [], [], false, self::jpeg())->status(), 'um uso só');
        self::$site->get(Queue::class)->work(20);
        $m = self::$site->again()->get(MediaLibrary::class)->find($id);
        self::assertNotNull($m);
        self::assertGreaterThanOrEqual(2, count($m->variants), 'tamanhos menores gerados');
        $found = self::$site->ok('media_search', ['query' => 'varanda']);
        self::assertSame($id, Data::str($found, 'media.0.id'));
        self::assertSame(1, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE action = 'media.uploaded' AND outcome = 'ok'"));
    }

    public function testRestrictedFileHasNoPublicAddress(): void
    {
        $lib = self::$site->get(MediaLibrary::class);
        $m = $lib->add(self::jpeg(600, 400), 'contrato.jpg', '', '', null, self::$site->actor());
        $public = self::$site->paths->media() . '/' . $m->path;
        self::assertFileExists($public);
        $r = self::$site->ok('media_update', ['media_id' => $m->publicId, 'visibility' => 'members']);
        clearstatcache();
        self::assertFileDoesNotExist($public, 'o endereço antigo deixa de existir');
        $url = Data::str($r, 'media.url');
        self::assertStringContainsString('/_ap/arquivo/', $url);
        self::assertSame(404, (new Browser(self::$site))->get($url)->status());
    }

    public function testFocalPointAndAltReachThePage(): void
    {
        $id = $this->add(self::jpeg(1700, 900), 'serra.jpg');
        self::$site->ok('media_update', ['media_id' => $id, 'alt' => 'Serra com neblina', 'focal_point' => ['x' => 20, 'y' => 70]]);
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Imagem']), 'changeset_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Imagem', 'blocks' => [['component' => 'core/image', 'props' => ['image' => $id]]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/imagem');
        self::assertStringContainsString('alt="Serra com neblina"', $b->body());
        self::assertMatchesRegularExpression('/width="\d+" height="\d+"/', $b->body(), 'reserva o espaço antes de carregar');
        self::assertStringNotContainsString('style=', $b->body());
    }
}
