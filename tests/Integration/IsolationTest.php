<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Plugins\Trials;
use AgentPress\Plugins\Versions;
use AgentPress\Security\Totp;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Tests\Server;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\TestCase;

/** O que ainda não foi ao ar nunca chega a quem visita: nem pela página guardada, nem pela fila, nem por um cache no caminho. */
final class IsolationTest extends TestCase
{
    private const LIVE = 'Mural no ar';
    private const DRAFT = 'Mural em teste';

    private static Server $server;
    private static Site $site;

    public static function setUpBeforeClass(): void
    {
        self::$server = Server::start();
        self::$site = self::$server->site;
        $secret = Totp::secret();
        self::$site->get(Users::class)->enable2fa(self::$site->owner, $secret, Totp::code($secret, intdiv(time(), 30)));
        self::$site->ok('plugin_write', ['plugin' => 'mural', 'files' => [
            ['path' => 'plugin.json', 'text' => '{"name": "Mural", "version": "1.0.0", "api": "1.0", "description": "Mural do teste."}'],
            ['path' => 'plugin.php', 'text' => "declare(strict_types=1);\n\nnamespace Plugin\\Mural;\n\nuse AgentPress\\Plugin\\{Plugin, Registry, Request, Response, Site};\n\nreturn new class implements Plugin {\n    public function register(Registry \$r): void\n    {\n        \$r->route('GET', '/mural/aviso', static fn (Site \$site, Request \$q): Response => Response::text('" . self::LIVE . "')->header('Cache-Control', 'public, max-age=600'));\n    }\n};\n"],
            ['path' => 'components/quadro/component.json', 'text' => '{"label": "Quadro", "description": "Quadro do teste.", "schema": {"type": "object", "properties": {}}, "example": {}}'],
            ['path' => 'components/quadro/template.twig', 'text' => '<p class="quadro">' . self::LIVE . '</p>'],
        ]]);
        self::$site->ok('plugin_activate', ['plugin' => 'mural']);
        self::publish('Início', static function (string $cs): void {
            self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Casa', 'path' => '/', 'blocks' => [['component' => 'mural/quadro', 'props' => (object) []]]]);
        });
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    protected function setUp(): void
    {
        // Sem nenhuma página guardada: é quando o ensaio poderia deixar a dele no lugar.
        self::$site->get(PageCache::class)->clear();
    }

    /** @param \Closure(string): void $fill */
    private static function publish(string $title, \Closure $fill): void
    {
        $cs = self::open($title);
        $fill($cs);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    private static function open(string $title): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => $title]), 'changeset_id');
    }

    /** Uma versão nova do plugin, com o CSS dela no tema do mesmo pacote. */
    private static function draft(string $cs, string $template = '<p class="quadro">' . self::DRAFT . '</p>'): string
    {
        $w = self::$site->ok('plugin_write', ['plugin' => 'mural', 'changeset_id' => $cs, 'base' => 'active', 'files' => [['path' => 'components/quadro/template.twig', 'text' => $template]]]);
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'custom_css' => '.quadro { letter-spacing: 0.07em; }']);

        return Data::str($w, 'version');
    }

    private static function assertPublicIsUntouched(string $when): void
    {
        for ($i = 0; $i < 2; ++$i) {
            $r = self::$server->get('/');
            self::assertSame(200, $r['status'], $when);
            self::assertStringContainsString(self::LIVE, $r['body'], $when);
            self::assertStringNotContainsString(self::DRAFT, $r['body'], $when);
        }
        self::assertStringContainsString('X-AgentPress-Cache: sim', $r['headers'], 'a segunda visita vem do cache, com a versão que está no ar');
    }

    private static function assertNobodyKeepsIt(string $headers, string $what): void
    {
        self::assertMatchesRegularExpression('/^Cache-Control: (?=.*no-store)(?=.*private)/mi', $headers, $what);
        self::assertDoesNotMatchRegularExpression('/^Cache-Control:.*(public|max-age)/mi', $headers, $what);
        self::assertDoesNotMatchRegularExpression('/^(ETag|Expires|Last-Modified):/mi', $headers, $what);
        self::assertMatchesRegularExpression('/^X-Robots-Tag: noindex/mi', $headers, $what);
    }

    public function testACheckedVersionNeverBecomesTheStoredPage(): void
    {
        $cs = self::open('Versão em teste');
        $version = self::draft($cs);
        $r = self::$site->ok('plugin_check', ['plugin' => 'mural', 'version' => $version]);
        self::assertTrue(Data::bool($r, 'ok'), json_encode($r) ?: '');
        self::assertSame(0, self::$site->get(PageCache::class)->count(), 'o ensaio não guarda página');
        self::assertPublicIsUntouched('depois de plugin_check');

        self::$site->get(PageCache::class)->clear();
        self::$site->ok('plugin_check', ['plugin' => 'mural', 'version' => $version, 'changeset_id' => $cs]);
        self::assertPublicIsUntouched('depois de plugin_check com o pacote');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testAPublicationThatFailsTheRehearsalLeavesNothingBehind(): void
    {
        $cs = self::open('Publicação que falha');
        self::draft($cs);
        self::$site->ok('plugin_write', ['plugin' => 'mural', 'changeset_id' => $cs, 'files' => [['path' => 'plugin.json', 'text' => '{"name": "Mural", "version": "1.0.0", "api": "1.0", "description": "Mural do teste.", "rehearse": [{"route": "GET /mural/aviso", "expect": {"contains": "texto que não existe"}}]}']]]);
        self::assertSame('plugin_rehearsal_failed', Data::str(self::$site->call('changeset_publish', ['changeset_id' => $cs])->data, 'error.code'));
        self::assertPublicIsUntouched('depois de um ensaio que falhou');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testARehearsalSeesTheWholePackageAndNobodyKeepsTheAnswer(): void
    {
        $cs = self::open('Pacote inteiro');
        $version = self::draft($cs);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Só no pacote', 'path' => '/so-no-pacote', 'blocks' => [['component' => 'mural/quadro', 'props' => (object) []]]]);
        $s = self::$site->again();
        $trials = $s->get(Trials::class);
        $raw = $trials->create(['mural' => Data::int($s->get(Versions::class)->find('mural', $version) ?? [], 'id')], $s->get(Db::class)->int('SELECT id FROM {changesets} WHERE public_id = ?', [$cs]));
        $header = [Trials::HEADER => $raw];
        try {
            $r = self::$server->request('GET', '/so-no-pacote/', '', $header);
            self::assertSame(200, $r['status'], 'a página do pacote existe no ensaio dele');
            self::assertStringContainsString(self::DRAFT, $r['body']);
            self::assertNobodyKeepsIt($r['headers'], 'página');
            self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $r['body'], $m));
            self::assertStringContainsString('letter-spacing:0.07em', self::$server->get('/media/' . $m[1])['body'], 'com os estilos do pacote');
            $route = self::$server->request('GET', '/mural/aviso', '', $header);
            self::assertSame(200, $route['status']);
            self::assertNobodyKeepsIt($route['headers'], 'rota de plugin que pede para ser guardada');
            self::assertNobodyKeepsIt(self::$server->request('GET', '/_ap/icone.svg', '', $header)['headers'], 'rota do sistema');
        } finally {
            $trials->close($raw);
        }
        self::assertMatchesRegularExpression('/^Cache-Control: .*max-age=600/mi', self::$server->get('/mural/aviso')['headers'], 'no ar, o plugin continua decidindo');
        self::assertSame(404, self::$server->get('/so-no-pacote/')['status']);
        self::assertPublicIsUntouched('depois do ensaio');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testAPreviewStaysWithWhoOpenedIt(): void
    {
        $cs = self::open('Prévia');
        self::draft($cs);
        self::$site->ok('redirect_save', ['from' => '/antigo', 'to' => '/']);
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url');
        $token = (string) parse_url($url, PHP_URL_QUERY);
        $r = self::$server->get('/?' . $token);
        self::assertStringContainsString(self::DRAFT, $r['body']);
        self::assertNobodyKeepsIt($r['headers'], 'prévia');
        $cookie = ['Cookie' => str_replace('previa=', 'ap_previa=', $token)];
        self::assertStringContainsString(self::DRAFT, self::$server->request('GET', '/', '', $cookie)['body']);
        $go = self::$server->request('GET', '/antigo', '', $cookie);
        self::assertSame(301, $go['status']);
        self::assertNobodyKeepsIt($go['headers'], 'um redirecionamento permanente ficaria no navegador para sempre');
        self::assertNobodyKeepsIt(self::$server->request('GET', '/mural/aviso', '', $cookie)['headers'], 'rota de plugin na prévia');
        self::assertSame(0, self::$site->get(PageCache::class)->count());
        self::assertPublicIsUntouched('depois da prévia');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testRealWorkWaitsForARequestOfTheLiveSite(): void
    {
        $cs = self::open('Fila');
        self::draft($cs);
        $url = Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url');
        $db = self::$site->get(Db::class);
        $s = self::$site->again();
        $s->get(\AgentPress\Queue\Queue::class)->push(\AgentPress\Site\PurgeJob::type(), ['tags' => ['nada']]);
        self::assertSame(1, self::waiting($db));
        self::$server->get('/?' . (string) parse_url($url, PHP_URL_QUERY));
        usleep(700_000);
        self::assertSame(1, self::waiting($db), 'a prévia não trabalha na fila com a versão em teste carregada');
        self::$server->get('/');
        for ($i = 0; $i < 40 && self::waiting($db) > 0; ++$i) {
            usleep(100_000);
        }
        self::assertSame(0, self::waiting($db), 'a visita comum trabalha');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    /** @phpstan-impure outra requisição muda a fila */
    private static function waiting(Db $db): int
    {
        return $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'cache.purge' AND status = 'queued'");
    }
}
