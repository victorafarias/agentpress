<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Ícones do site, fontes declaradas no tema e a biblioteca que não troca um arquivo por outro. */
final class IconsAndFontsTest extends IntegrationTestCase
{
    private const BADGE = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" onload="alert(1)"><defs><linearGradient id="g"><stop offset="0" stop-color="#ff0000"/></linearGradient></defs><style>.a{fill:url(#g)}.b{fill:#00ff00}</style><script>alert(1)</script><path class="a" d="M0 0h48v24z"/><path class="b" d="M0 24h48v24z"/></svg>';

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Identidade', 'reason' => 'Teste.']), 'changeset_id');
    }

    /** @param array<string, mixed> $args */
    private static function code(string $tool, array $args): string
    {
        return Data::str(self::$site->call($tool, $args)->data, 'error.code', 'sem erro');
    }

    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    private static function add(string $bytes, string $name, bool $keep = false): \AgentPress\Media\Media
    {
        return self::$site->get(MediaLibrary::class)->add($bytes, $name, 'Teste', '', null, self::$site->actor(), $keep);
    }

    private static function font(): string
    {
        $f = dirname(__DIR__, 2) . '/node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2';

        return is_file($f) ? (string) file_get_contents($f) : self::markTestSkipped('sem os pacotes de fonte');
    }

    public function testAnIconOfTheSiteWorksLikeTheOnesOfTheSystem(): void
    {
        $cs = self::open();
        self::assertSame('icon_reserved', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'star', 'svg' => self::BADGE]));
        self::assertSame('invalid_handle', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'Selo da Casa', 'svg' => self::BADGE]));
        self::assertSame('icon_invalid', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'svg' => '<p>oi</p>']));
        self::assertSame('icon_invalid', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><script>1</script></svg>']));
        self::assertSame('icon_too_big', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="' . str_repeat('M0 0h1 ', 5000) . '"/></svg>']));
        self::$site->ok('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'svg' => self::BADGE, 'label' => 'Selo', 'color' => 'original']);
        self::$site->ok('icon_save', ['changeset_id' => $cs, 'icon' => 'folha', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="10" fill="none" stroke="#123456"><path d="M1 1h8" fill="red"/></svg>']);
        $page = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Selos', 'path' => '/selos', 'blocks' => [
            ['component' => 'core/icon', 'props' => ['icon' => 'selo', 'alt' => 'Produto da serra']], ['component' => 'core/icon', 'props' => ['icon' => 'selo', 'text' => 'Outro']],
            ['component' => 'core/cards', 'props' => ['items' => [['title' => 'Folha', 'icon' => 'folha']]]],
        ]]), 'entry_id');
        self::assertSame('invalid_blocks', self::code('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'x', 'path' => '/x', 'blocks' => [['component' => 'core/icon', 'props' => ['icon' => 'nao-existe']]]]));
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $names = self::$site->ok('icon_list');
        self::assertContains('star', Data::strings($names, 'core'));
        self::assertSame(['folha', 'selo'], array_column(Data::maps($names, 'site'), 'icon'));

        $b = (new Browser(self::$site))->get('/selos');
        $h = $b->body();
        self::assertStringNotContainsString('alert(1)', $h);
        self::assertStringNotContainsString('onload', $h);
        self::assertStringNotContainsString('style=', $h);
        self::assertStringContainsString('role="img" aria-label="Produto da serra"', $h);
        // Dois desenhos iguais na mesma página: cada um aponta para o próprio degradê.
        self::assertSame(2, preg_match_all('/id="(i\d+-g)".*?fill="url\(#\1\)"/s', $h, $m));
        self::assertCount(2, array_unique($m[1]));
        self::assertStringContainsString('stop-color="#ff0000"', $h, 'as cores do desenho');
        self::assertStringContainsString('fill="#00ff00"', $h);
        self::assertMatchesRegularExpression('#viewBox="0 0 20 10"[^>]* fill="currentColor" aria-hidden="true"><g fill="none" stroke="currentColor"><path d="M1 1h8" fill="currentColor"/></g></svg>#', $h, 'a cor do texto em volta');

        // Trocar o desenho refaz a página em cache; tirar um em uso é recusado; desfazer traz de volta.
        $cs = self::open();
        self::$site->ok('icon_save', ['changeset_id' => $cs, 'icon' => 'folha', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 5 5"><circle r="2"/></svg>']);
        self::assertSame('icon_in_use', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'remove' => true]));
        self::assertSame('icon_not_found', self::code('icon_save', ['changeset_id' => $cs, 'icon' => 'nenhum', 'remove' => true]));
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('<circle r="2"/>', $b->get('/selos')->body());
        self::$site->ok('changeset_revert', ['changeset_id' => $cs]);
        self::assertStringNotContainsString('<circle r="2"/>', $b->get('/selos')->body());
        $cs = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $page, 'blocks' => []]);
        self::assertTrue(self::$site->ok('icon_save', ['changeset_id' => $cs, 'icon' => 'selo', 'remove' => true])['removed']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(['folha'], array_column(Data::maps(self::$site->ok('icon_list'), 'site'), 'icon'));
    }

    public function testFontsFromTheLibraryAreServedFromHere(): void
    {
        $font = self::add(self::font(), 'marca.ttf');
        self::assertSame(['font/woff2', true], [$font->mime, str_ends_with($font->path, '.woff2')], 'o tipo vem do conteúdo');
        $photo = self::add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0"/></svg>', 'x.svg');
        $cs = self::open();
        foreach ([
            ['source' => 'media', 'family' => 'Marca', 'files' => [['media' => $photo->publicId]]],
            ['source' => 'media', 'family' => 'Marca"; } body { display: none', 'files' => [['media' => $font->publicId]]],
            ['source' => 'media', 'family' => 'Marca', 'files' => [['media' => $font->publicId, 'weight' => '400;x']]],
            ['source' => 'media', 'family' => 'Marca', 'files' => []],
            ['source' => 'https://fora.example', 'family' => 'Marca'],
        ] as $bad) {
            self::assertSame('invalid_theme', self::code('theme_update', ['changeset_id' => $cs, 'fonts' => ['marca' => $bad]]), (string) json_encode($bad));
        }
        self::assertSame('invalid_theme', self::code('theme_update', ['changeset_id' => $cs, 'fonts' => ['inter' => ['source' => 'media', 'family' => 'Marca', 'files' => [['media' => $font->publicId]]]]]));
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'fonts' => ['marca' => ['source' => 'media', 'family' => 'Marca Serra', 'fallback' => 'serif', 'files' => [['media' => $font->publicId, 'weight' => '100 900']]]], 'type' => ['heading' => 'marca', 'body' => 'inter']]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Letras', 'path' => '/letras', 'blocks' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/letras');
        $css = self::css($b->body());
        self::assertStringContainsString('@font-face{font-family:"Marca Serra";src:url("/media/' . $font->path . '") format("woff2");font-weight:100 900;', $css);
        self::assertStringContainsString('--fonte-titulo:"Marca Serra",Georgia,serif', $css);
        self::assertStringContainsString('/assets/fontes/inter-latin.woff2', $css);
        self::assertStringNotContainsString('googleapis', $b->body() . $b->header('Content-Security-Policy'));
        self::assertSame('invalid_theme', self::code('theme_update', ['changeset_id' => self::open(), 'fonts' => ['marca' => null]]), 'fonte em uso não some');

        // O arquivo saiu da biblioteca: a página segue com a reserva e o sistema avisa.
        self::$site->ok('media_update', ['media_id' => $font->publicId, 'trash' => true]);
        $css = self::css($b->get('/letras')->body());
        self::assertStringNotContainsString('"Marca Serra";src', $css);
        self::assertStringContainsString('--fonte-titulo:"Marca Serra",Georgia,serif', $css);
        self::assertStringContainsString('fonts_that_do_not_load', (string) json_encode(self::$site->ok('site_diagnose')));
    }

    public function testGoogleFontsOnlyWhenTheOwnerTurnsThemOn(): void
    {
        $font = ['source' => 'google', 'family' => 'Playfair Display', 'weights' => [700, 400], 'italic' => true, 'fallback' => 'serif'];
        $cs = self::open();
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'fonts' => ['playfair' => $font]]);
        self::assertStringContainsString('Only the owner', (string) json_encode($o->data));
        self::assertSame('invalid_settings', self::code('settings_update', ['settings' => ['fonts.provider' => 'google']]), 'o agente não liga');
        self::$site->get(Settings::class)->set('fonts.provider', 'google');
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'fonts' => ['playfair' => $font], 'type' => ['heading' => 'playfair', 'body' => 'karla']]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Google', 'path' => '/google', 'blocks' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/google');
        self::assertStringContainsString('<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,400;1,700&amp;display=swap">', $b->body());
        $csp = $b->header('Content-Security-Policy');
        self::assertMatchesRegularExpression('#style-src [^;]*/_estilo/ https://fonts\.googleapis\.com/css2;#', $csp);
        self::assertStringContainsString("font-src 'self' https://fonts.gstatic.com;", $csp);
        self::assertDoesNotMatchRegularExpression('#(script|connect|frame|img)-src[^;]*google#', $csp);
        self::$site->get(Settings::class)->set('fonts.provider', '');
        self::$site->get(\AgentPress\Site\PageCache::class)->clear();
        $b->get('/google');
        self::assertStringNotContainsString('googleapis', $b->body() . $b->header('Content-Security-Policy'));
        self::assertStringContainsString('--fonte-titulo:"Playfair Display",Georgia,serif', self::css($b->body()));
    }

    public function testTheLibraryNeverHandsBackAnotherFile(): void
    {
        $icon = static fn (string $c): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><style>.a{fill:' . $c . '}</style><path class="a" d="M0 0h9v9z"/></svg>';
        $red = self::add($icon('#ff0000'), 'icone.svg');
        $blue = self::add($icon('#0000ff'), 'icone.svg');
        self::assertNotSame($red->publicId, $blue->publicId);
        self::assertNotSame($red->path, $blue->path);
        $lib = self::$site->get(MediaLibrary::class);
        self::assertStringContainsString('#ff0000', (string) $lib->read($red));
        self::assertStringContainsString('#0000ff', (string) $lib->read($blue));
        // Mesmo resultado depois de limpos, mas chegaram diferentes: são dois, e a resposta diz quando é o mesmo.
        $a = self::add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 7 7"><path d="M0 0"/></svg>', 'a.svg');
        $b = self::add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 7 7"><path d="M0 0" data-tema="escuro"/></svg>', 'a.svg');
        self::assertNotSame($a->publicId, $b->publicId);
        self::assertFalse($b->reused);
        $again = self::add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 7 7"><path d="M0 0"/></svg>', 'outro-nome.svg');
        self::assertSame([$a->publicId, true], [$again->publicId, $again->reused]);
        self::assertTrue($lib->describe($again)['reused']);

        $im = imagecreatetruecolor(700, 300);
        self::assertNotFalse($im);
        imagefilledrectangle($im, 10, 10, 300, 200, (int) imagecolorallocate($im, 200, 30, 90));
        ob_start();
        imagepng($im, null, 9);
        $png = (string) ob_get_clean();
        $kept = self::add($png, 'logo.png', true);
        self::assertSame(bin2hex($png), bin2hex((string) $lib->read($kept)));
        self::assertTrue($lib->describe($kept)['original']);
        self::assertSame(['logo.png', 700, 300], [$kept->fileName, $kept->width, $kept->height]);
        $usual = self::add($png, 'logo.png');
        self::assertNotSame($kept->publicId, $usual->publicId, 'com e sem recompressão são dois arquivos');
        self::assertFalse($usual->original);
        self::assertSame($kept->publicId, self::add($png, 'logo.png', true)->publicId);
        $o = self::$site->ok('media_upload', ['file_name' => 'selo.png', 'alt' => 'Selo', 'keep_original' => true]);
        $r = (new Browser(self::$site))->send('PUT', (string) parse_url(Data::str($o, 'upload_url'), PHP_URL_PATH), body: $png);
        self::assertStringContainsString('"original":true', $r->body());
    }
}
