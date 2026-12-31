<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Audit\Actor;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Configurações, medição, redirecionamentos, termos e mídia podem esperar a publicação de um pacote, com prévia e volta. */
final class SettingsInChangesetTest extends IntegrationTestCase
{
    private const ADS = ['id' => 'anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-123456789'], 'events' => [['name' => 'conversion', 'params' => ['send_to' => 'AW-123456789/antes']]]];

    private static function open(string $title = 'Configurações'): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => $title, 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function publish(string $cs): void
    {
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    private static function revert(string $cs): void
    {
        self::$site->ok('changeset_revert', ['changeset_id' => $cs, 'reason' => 'Teste.']);
    }

    /** @param array<string, mixed> $in */
    private static function page(string $cs, array $in): string
    {
        return Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page'] + $in), 'entry_id');
    }

    /** O que quem visita recebe, sem nada guardado de antes. */
    private static function live(string $path = '/', bool $follow = true): Browser
    {
        return (new Browser(self::$site->again()))->get($path, [], $follow);
    }

    private static function preview(string $cs, string $path = '/', bool $follow = true): Browser
    {
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => $path]), 'url');

        return (new Browser(self::$site->again()))->get(str_replace('https://casa.example', '', $url), [], $follow);
    }

    /** @return array<string, array<string, mixed>> por kind e handle */
    private static function items(string $cs): array
    {
        $out = [];
        foreach (Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs]), 'items') as $i) {
            $out[Data::str($i, 'kind') . ':' . Data::str($i, 'handle')] = $i;
        }

        return $out;
    }

    private static function setting(string $name): mixed
    {
        return self::$site->again()->get(Settings::class)->get($name);
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $cs = self::open('Começo');
        self::page($cs, ['title' => 'Início', 'path' => '/', 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Bem-vinda.</p>']]]]);
        self::publish($cs);
    }

    /** O teste de aceite pedido: um evento e um dado da organização. */
    public function testAnEventAndAnOrganizationDatumWaitForTheChangeset(): void
    {
        $r = self::$site->ok('tracking_save', self::ADS);
        self::assertTrue($r['live']);
        self::assertStringContainsString('already live', Data::str($r, 'note'), 'sem o pacote, a resposta diz que já vale');
        self::assertTrue(self::$site->ok('settings_update', ['settings' => ['seo.organization' => ['name' => 'Casa Aroeira', 'phone' => '+55 11 1111-1111']]])['live']);
        $version = self::setting('consent.version');

        $cs = self::open();
        $r = self::$site->ok('tracking_save', ['changeset_id' => $cs, 'id' => 'anuncios', 'events' => [['name' => 'conversion', 'params' => ['send_to' => 'AW-123456789/depois']]]]);
        self::assertFalse($r['live']);
        self::assertSame($cs, $r['changeset_id']);
        self::assertArrayNotHasKey('notice', $r, 'a mesma empresa não pede outra escolha');
        self::assertFalse(self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['seo.organization' => ['phone' => '+55 11 2222-2222']]])['live']);
        // Uma segunda mudança no mesmo pacote parte do que ele já tem.
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['seo.organization' => ['email' => 'oi@casa.example']]]);

        $items = self::items($cs);
        self::assertCount(2, $items);
        self::assertSame('update', $items['setting:seo.organization']['operation']);
        $changes = array_column(Data::maps($items['setting:seo.organization'], 'changes'), null, 'field');
        self::assertSame(['+55 11 1111-1111', '+55 11 2222-2222'], [$changes['seo.organization.phone']['before'] ?? null, $changes['seo.organization.phone']['after'] ?? null]);
        self::assertStringContainsString('AW-123456789/depois', Json::encode($items['setting:integrations.tracking']['changes']));
        $row = Data::maps(self::$site->ok('changeset_list', ['status' => 'open', 'limit' => 1]), 'changesets')[0];
        self::assertSame([$cs, 2], [$row['changeset_id'], $row['items']]);

        $check = static function (string $html, string $phone, string $event): void {
            self::assertStringContainsString('"telephone":"' . $phone . '"', $html);
            self::assertStringContainsString('AW-123456789/' . $event, $html);
            self::assertStringNotContainsString('AW-123456789/' . ($event === 'antes' ? 'depois' : 'antes'), $html);
        };
        $check(self::live()->body(), '+55 11 1111-1111', 'antes');

        $b = self::preview($cs);
        $check(explode('<aside class="previa"', $b->body())[0], '+55 11 2222-2222', 'depois');
        self::assertStringContainsString('data-ap-tracking-previa', $b->body());
        self::assertStringNotContainsString('data-item="anuncios"', $b->body(), 'na prévia nada é enviado');
        self::assertStringNotContainsString('googletagmanager', $b->header('Content-Security-Policy'));
        self::assertStringContainsString('também muda 2 itens', $b->text());
        self::assertStringContainsString('seo.organization.phone: +55 11 2222-2222', $b->text());
        $check(self::live()->body(), '+55 11 1111-1111', 'antes');

        self::publish($cs);
        $check(self::live()->body(), '+55 11 2222-2222', 'depois');
        self::assertSame('oi@casa.example', Data::str(Data::toMap(self::setting('seo.organization')), 'email'));
        self::assertSame($version, self::setting('consent.version'));

        self::revert($cs);
        $check(self::live()->body(), '+55 11 1111-1111', 'antes');
        self::assertSame(['type' => 'Organization', 'name' => 'Casa Aroeira', 'phone' => '+55 11 1111-1111', 'email' => '', 'address' => ''], array_replace(Settings::DEFAULTS['seo.organization'], Data::toMap(self::setting('seo.organization'))));

        $h = (new Browser(self::$site))->login()->get('/painel/historico/' . $cs)->text();
        self::assertStringContainsString('seo.organization.phone', $h);
        self::assertStringContainsString('Configuração, alterado', $h);
    }

    public function testNothingEntersOverAValueChangedOnTheSite(): void
    {
        self::$site->ok('settings_update', ['settings' => ['site.footer_text' => 'Primeiro']]);
        $cs = self::open();
        self::page($cs, ['title' => 'Junto', 'path' => '/junto']);
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.footer_text' => 'Do pacote']]);
        self::$site->ok('settings_update', ['settings' => ['site.footer_text' => 'Direto no site']]);

        self::assertSame(['setting'], array_column(Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs]), 'conflicts'), 'kind'), 'dá para ver antes de publicar');
        $e = self::$site->call('changeset_publish', ['changeset_id' => $cs])->data;
        self::assertSame('live_value_changed', Data::str($e, 'error.code'));
        self::assertStringContainsString('Direto no site', Json::encode($e));
        self::assertSame(404, self::live('/junto')->status(), 'entra tudo ou nada');
        self::assertSame('Direto no site', self::setting('site.footer_text'));

        // Desfazer também não passa por cima de um valor mais novo.
        $cs = self::open();
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.footer_text' => 'Terceiro']]);
        self::publish($cs);
        self::$site->ok('settings_update', ['settings' => ['site.footer_text' => 'Quarto']]);
        self::assertSame('live_value_changed', Data::str(self::$site->call('changeset_revert', ['changeset_id' => $cs, 'reason' => 'x'])->data, 'error.code'));
        self::assertSame('Quarto', self::setting('site.footer_text'));
        // Se alguém já devolveu o valor de antes, não há o que fazer, e o pacote conta como desfeito.
        self::$site->ok('settings_update', ['settings' => ['site.footer_text' => 'Direto no site']]);
        self::revert($cs);
        self::assertSame('reverted', self::$site->ok('changeset_get', ['changeset_id' => $cs])['status']);

        // Voltar ao valor do site tira a mudança do pacote.
        $cs = self::open();
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.footer_text' => 'Outro']]);
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.footer_text' => 'Direto no site']]);
        self::assertSame([], self::items($cs));
        self::assertSame('changeset_empty', Data::str(self::$site->call('changeset_publish', ['changeset_id' => $cs])->data, 'error.code'));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testSettingsNeedTheirOwnPermissionToGoLiveOrBack(): void
    {
        $editor = self::$site->agent('Redator', ['content:read', 'content:write', 'content:publish']);
        $cs = self::open();
        self::assertSame('missing_scope', Data::str(self::$site->call('settings_update', ['changeset_id' => $cs, 'settings' => ['site.name' => 'X']], $editor)->data, 'error.code'));
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.description' => 'Pousada na serra']]);
        self::assertStringContainsString('settings:write', Json::encode(self::$site->call('changeset_publish', ['changeset_id' => $cs], $editor)->data));
        self::publish($cs);
        self::assertStringContainsString('settings:write', Json::encode(self::$site->call('changeset_revert', ['changeset_id' => $cs, 'reason' => 'x'], $editor)->data));
        self::revert($cs);

        // Termo e mídia são conteúdo: quem publica conteúdo publica os dois. E ninguém precisa da permissão de código.
        $cs = self::open();
        self::$site->ok('term_save', ['changeset_id' => $cs, 'taxonomy' => 'category', 'name' => 'Só conteúdo'], $editor);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs], $editor);
        self::$site->ok('changeset_revert', ['changeset_id' => $cs, 'reason' => 'x'], $editor);
        // O que é só do proprietário continua sendo, com ou sem pacote.
        $cs = self::open();
        self::assertSame('invalid_settings', Data::str(self::$site->call('settings_update', ['changeset_id' => $cs, 'settings' => ['mail.smtp_password' => 'x']])->data, 'error.code'));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testRedirectsWaitAndComeBack(): void
    {
        $cs = self::open('Páginas');
        self::page($cs, ['title' => 'Destino', 'path' => '/destino']);
        self::page($cs, ['title' => 'Outro destino', 'path' => '/outro-destino']);
        $old = self::page($cs, ['title' => 'De saída', 'path' => '/de-saida']);
        self::publish($cs);
        self::$site->ok('redirect_save', ['from' => '/campanha', 'to' => '/destino']);
        self::$site->ok('redirect_save', ['from' => '/atalho', 'to' => '/nao-existe-ainda']);

        $cs = self::open();
        self::assertFalse(self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/campanha', 'to' => '/outro-destino'])['live']);
        self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/novo', 'to' => '/destino', 'permanent' => false]);
        // Quem apontava para a origem vai direto ao fim, e o pacote guarda isso para poder voltar.
        self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/nao-existe-ainda', 'to' => '/destino']);
        self::assertSame(['create', 'update'], [self::items($cs)['redirect:/nao-existe-ainda']['operation'], self::items($cs)['redirect:/atalho']['operation']]);
        // A página que sai neste pacote pode deixar um redirecionamento no lugar.
        self::assertSame('redirect_over_page', Data::str(self::$site->call('redirect_save', ['changeset_id' => $cs, 'from' => '/de-saida', 'to' => '/destino'])->data, 'error.code'));
        self::$site->ok('content_trash', ['changeset_id' => $cs, 'entry_id' => $old]);
        self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/de-saida', 'to' => '/destino']);
        self::assertSame('redirect_loop', Data::str(self::$site->call('redirect_save', ['changeset_id' => $cs, 'from' => '/destino-antigo', 'to' => '/destino-antigo'])->data, 'error.code'));

        $to = static fn (Browser $b): string => explode('?', str_replace('https://casa.example', '', $b->header('Location')))[0];
        self::assertSame('/destino/', $to(self::live('/campanha/', false)));
        self::assertSame(404, self::live('/novo/', false)->status());
        self::assertSame('/outro-destino/', $to(self::preview($cs, '/campanha', false)));
        self::assertSame('/destino/', $to(self::preview($cs, '/novo', false)));
        self::assertStringContainsString('class="previa"', self::preview($cs, '/campanha')->body(), 'o destino abre ainda na prévia');
        self::publish($cs);
        self::assertSame(['/outro-destino/', '/destino/', '/destino/', '/destino/', '/destino/'], array_map(static fn (string $p): string => $to(self::live($p, false)), ['/campanha/', '/novo/', '/nao-existe-ainda/', '/atalho/', '/de-saida/']));
        self::revert($cs);
        self::assertSame('/destino/', $to(self::live('/campanha/', false)));
        self::assertSame([404, 404, 200], array_map(static fn (string $p): int => self::live($p, false)->status(), ['/novo/', '/nao-existe-ainda/', '/de-saida/']));
        self::assertSame('/nao-existe-ainda', Data::str(Data::maps(self::$site->ok('redirect_list', ['from' => '/atalho']), 'redirects')[0], 'to'));

        // Tirar também espera.
        $cs = self::open();
        self::assertTrue(self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/campanha', 'to' => ''])['removed']);
        self::assertSame([301, 404], [self::live('/campanha/', false)->status(), self::preview($cs, '/campanha', false)->status()]);
        self::publish($cs);
        self::assertSame(404, self::live('/campanha/', false)->status());
        self::revert($cs);
        self::assertSame('/destino/', $to(self::live('/campanha/', false)));
    }

    public function testTermsAndMediaGoWithThePagesThatUseThem(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 30));
        $photo = self::$site->get(MediaLibrary::class)->add((string) ob_get_clean(), 'serra.png', 'Serra', '', null, Actor::system())->publicId;
        $cs = self::open('Fotos');
        self::page($cs, ['title' => 'Foto', 'path' => '/foto', 'blocks' => [['component' => 'core/image', 'props' => ['image' => $photo]]]]);
        self::publish($cs);

        $cs = self::open();
        $r = self::$site->ok('term_save', ['changeset_id' => $cs, 'taxonomy' => 'category', 'name' => 'Bastidores']);
        self::assertTrue($r['created']);
        // Quem vem depois, e o termo de cima criado por último, já se enxergam no pacote.
        $child = Data::str(self::$site->ok('term_save', ['changeset_id' => $cs, 'taxonomy' => 'category', 'name' => 'Cozinha', 'parent' => 'bastidores']), 'id');
        $post = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'post', 'title' => 'Dia de feira', 'terms' => ['category' => ['cozinha']]]), 'entry_id');
        $m = self::$site->ok('media_update', ['changeset_id' => $cs, 'media_id' => $photo, 'alt' => 'Serra com neblina', 'visibility' => 'members']);
        self::assertFalse($m['live']);
        self::assertArrayHasKey('access', $m, 'quem pode abrir o arquivo só muda ao publicar');
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {terms} WHERE slug IN ('bastidores', 'cozinha')"));
        self::assertStringContainsString('alt="Serra"', self::live('/foto')->body());
        $b = self::preview($cs, '/foto')->body();
        self::assertStringContainsString('alt="Serra com neblina"', $b);
        self::assertStringContainsString('/media/', $b);

        self::publish($cs);
        self::assertSame('bastidores', self::db()->value("SELECT p.slug FROM {terms} t JOIN {terms} p ON p.id = t.parent_id WHERE t.slug = 'cozinha'"));
        self::assertSame(['category' => ['cozinha']], self::$site->ok('content_get', ['entry_id' => $post])['terms']);
        self::assertStringNotContainsString('alt="Serra"', self::live('/foto')->body());
        self::assertSame('members', Data::str(self::$site->ok('media_search', ['query' => 'neblina']), 'media.0.visibility'));

        // Outro texto passou a usar o termo: desfazer o tiraria dele sem ninguém ver.
        $cs2 = self::open();
        $other = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs2, 'type' => 'post', 'title' => 'Outra feira', 'terms' => ['category' => ['cozinha']]]), 'entry_id');
        self::publish($cs2);
        self::assertSame('term_in_use', Data::str(self::$site->call('changeset_revert', ['changeset_id' => $cs, 'reason' => 'x'])->data, 'error.code'));
        self::assertStringNotContainsString('alt="Serra"', self::live('/foto')->body(), 'nada voltou pela metade');
        $cs2 = self::open();
        self::$site->ok('content_update', ['changeset_id' => $cs2, 'entry_id' => $other, 'terms' => ['category' => []]]);
        // Um termo que muda de endereço em um pacote já responde nele na prévia.
        self::publish($cs2);
        $cs2 = self::open();
        self::$site->ok('term_save', ['changeset_id' => $cs2, 'taxonomy' => 'category', 'term_id' => $child, 'name' => 'Forno', 'slug' => 'forno', 'parent' => 'bastidores']);
        $archive = Data::str(Data::maps(self::$site->ok('content_type_list', ['type' => 'post']), 'types')[0], 'archive_path');
        self::assertStringContainsString('Dia de feira', self::preview($cs2, $archive . '/category/forno')->body());
        self::assertSame(404, self::preview($cs2, $archive . '/category/cozinha')->status());
        self::assertSame(200, self::live($archive . '/category/cozinha')->status());
        self::$site->ok('changeset_discard', ['changeset_id' => $cs2]);

        self::revert($cs);
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {terms} WHERE slug IN ('bastidores', 'cozinha')"));
        self::assertStringContainsString('alt="Serra"', self::live('/foto')->body());

        // Da lixeira também se volta.
        $cs = self::open();
        self::$site->ok('media_update', ['changeset_id' => $cs, 'media_id' => $photo, 'trash' => true]);
        self::assertStringNotContainsString('alt="Serra"', self::preview($cs, '/foto')->body());
        self::publish($cs);
        self::assertStringNotContainsString('alt="Serra"', self::live('/foto')->body());
        self::revert($cs);
        self::assertStringContainsString('alt="Serra"', self::live('/foto')->body());
    }

    public function testTheCookieNoticeIsShownInThePreviewAndAsksAgainOnlyWhenPublished(): void
    {
        $version = self::setting('consent.version');
        $cs = self::open();
        self::assertStringNotContainsString('data-consentimento-caixa', self::preview($cs)->body());
        $r = self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['consent.text' => ['title' => 'Biscoitos da casa']]]);
        self::assertStringContainsString('once the changeset is published', Data::str($r, 'notice'));
        self::assertSame($version, self::setting('consent.version'));
        $b = self::preview($cs)->body();
        self::assertStringContainsString('Biscoitos da casa', $b);
        self::assertMatchesRegularExpression('/data-consentimento-caixa[^>]* data-previa/', $b, 'a escolha de quem revisa não é guardada');
        self::assertStringNotContainsString('Biscoitos da casa', self::live()->body());
        self::publish($cs);
        self::assertNotSame($version, self::setting('consent.version'), 'quem aceitou outro texto é perguntado de novo');
        self::assertStringContainsString('Biscoitos da casa', self::live()->body());
        self::revert($cs);
        self::assertStringNotContainsString('Biscoitos da casa', self::live()->body());
    }

    public function testAScheduledChangesetTakesTheSettingsAlong(): void
    {
        $cs = self::open();
        self::$site->ok('settings_update', ['changeset_id' => $cs, 'settings' => ['site.footer_text' => 'Horário de verão']]);
        self::assertTrue(self::$site->ok('changeset_publish', ['changeset_id' => $cs, 'publish_at' => '2099-01-01T08:00'])['scheduled']);
        self::assertNotSame('Horário de verão', self::setting('site.footer_text'));
        $c = self::$site->get(\AgentPress\Content\Changesets::class);
        $c->publish($c->find($cs), Actor::system());
        self::assertSame('Horário de verão', self::setting('site.footer_text'));
    }
}
