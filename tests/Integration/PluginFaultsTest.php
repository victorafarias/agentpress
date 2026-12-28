<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Agents\Agents;
use AgentPress\Database\Db;
use AgentPress\Plugins\Versions;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Server;
use AgentPress\Tests\Site;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A coleção de plugins defeituosos, em um servidor de verdade. Cada defeito entra no ar direto pelo banco,
 * como se a checagem e o ensaio não o tivessem visto. A regra: no máximo uma requisição por defeito.
 */
final class PluginFaultsTest extends TestCase
{
    private const DEFECTS = [
        'exceção' => ["throw new \\RuntimeException('defeito');", 'fatal'],
        'função que não existe' => ['nao_existe();', 'fatal'],
        'tipo errado' => ['(static fn (int $x): int => $x)("abc");', 'fatal'],
        'recursão sem fim' => ['$f = static function () use (&$f) { return $f() + 1; }; $f();', 'fatal|memory|exit'],
        'erro de compilação' => ["eval('class Repetida {} class Repetida {}');", 'fatal'],
        'memória' => ['$x = []; while (true) { $x[] = str_repeat("x", 1_000_000); }', 'memory'],
        'laço infinito' => ['while (true) { $x = 1; }', 'timeout'],
        'espera longa' => ['sleep(11);', 'timeout'],
        'exit' => ['exit("tchau");', 'exit'],
        'die com cabeçalho e buffers' => ['while (ob_get_level() > 0) { ob_end_clean(); } header("X-Plugin: 1"); echo "metade"; die();', 'exit'],
        'processo morto' => ['posix_kill(getmypid(), 9);', 'exit'],
        'deixa transação aberta' => ['$site->db->transaction(static function () use ($site) { $site->db->insert("notes", ["text" => "meio"]); exit; });', 'exit'],
        'esgota o encerramento' => ['register_shutdown_function(static function () { while (true) { $x = 1; } }); throw new \\RuntimeException("defeito");', 'fatal|exit'],
    ];

    private static Server $server;
    private static Site $site;
    private static int $good = 0;
    private static string $token = '';

    public static function setUpBeforeClass(): void
    {
        self::$server = Server::start();
        self::$site = self::$server->site;
        $s = self::$site;
        $cs = Data::toStr($s->ok('changeset_open', ['title' => 'Páginas'])['changeset_id']);
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Casa Aroeira', 'path' => '/', 'fields' => []]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $s->ok('plugin_write', ['plugin' => 'teste', 'files' => self::files('/* boa */')]);
        $a = $s->ok('plugin_activate', ['plugin' => 'teste']);
        self::assertTrue(Data::bool($a, 'rehearsal.ran'));
        self::$good = $s->get(Db::class)->int('SELECT active_version_id FROM {plugins}');
        $cs = Data::toStr($s->ok('changeset_open', ['title' => 'Bloco'])['changeset_id']);
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Com bloco', 'path' => '/com-bloco', 'blocks' => [['component' => 'teste/caixa', 'props' => []], ['component' => 'core/text', 'props' => ['html' => '<p>Texto da casa.</p>']]]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $p = $s->agent('Recepção', ['content:read', 'plugin:teste']);
        [self::$token] = $s->get(Agents::class)->issue('personal', $p->agentId, ['content:read', 'plugin:teste'], '+1 day');
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /** @return list<array{path: string, text: string}> */
    private static function files(string $route = '', string $component = '', string $register = '', string $tool = '', string $job = '', string $top = ''): array
    {
        return [
            ['path' => 'plugin.json', 'text' => '{"name": "Teste", "version": "1.0.0", "api": "1.0", "tables": ["notes"], "tools": ["ping"]}'],
            ['path' => 'migrations/001_inicio.sql', 'text' => 'CREATE TABLE {notes} (id INT AUTO_INCREMENT PRIMARY KEY, text VARCHAR(200));'],
            ['path' => 'components/caixa/component.json', 'text' => '{"label": "Caixa", "schema": {"type": "object", "properties": {}}, "example": {}}'],
            ['path' => 'components/caixa/template.twig', 'text' => '<p>caixa {{ data.v }}</p>'],
            ['path' => 'plugin.php', 'text' => <<<PHP
                namespace Plugin\\Teste;
                use AgentPress\\Plugin\\{Plugin, Registry, Response, Site, Tool};
                $top
                return new class implements Plugin {
                    public function register(Registry \$r): void
                    {
                        $register
                        \$r->route('GET', '/teste', static function (Site \$site) { $route return Response::text('ok'); });
                        \$r->route('POST', '/teste', static function (Site \$site) { $route return Response::text('ok'); });
                        \$r->component('caixa', static function (Site \$site) { $component return ['v' => 'boa']; }, live: true);
                        \$r->tool(new Tool('ping', 'Ping.', [], static function (Site \$site): array { $tool return ['pong' => true]; }, visitorData: false));
                        \$r->job('tarefa', static function (Site \$site): void { $job });
                    }
                };
                PHP],
        ];
    }

    /** Coloca a versão defeituosa no ar por fora das conferências, com a boa como anterior. */
    private function force(array $files, bool $stable = false): int
    {
        $content = [];
        foreach ($files as $f) {
            $content[Data::str($f, 'path')] = (str_ends_with(Data::str($f, 'path'), '.php') ? '<?php ' : '') . Data::str($f, 'text');
        }
        $s = self::$site->again();
        $v = $s->get(Versions::class)->create('teste', $content, Json::map($content['plugin.json']), ['errors' => [], 'warnings' => []], null);
        $id = Data::int($v, 'id');
        $s->get(Db::class)->exec('DELETE FROM {plugin_incidents}');
        $s->get(Db::class)->exec('UPDATE {plugins} SET status = ?, active_version_id = ?, previous_version_id = ?, probation_until = ?, strict = 0', [$stable ? 'active' : 'probation', $id, self::$good, $stable ? null : Clock::sql('+24 hours')]);
        $s->get(\AgentPress\Site\PageCache::class)->clear();

        return $id;
    }

    /** @return array{active: int, status: string, kinds: list<mixed>, action: string} */
    private static function state(): array
    {
        $db = self::$site->get(Db::class);
        $p = $db->row('SELECT * FROM {plugins}') ?? [];

        return ['active' => Data::int($p, 'active_version_id'), 'status' => Data::str($p, 'status'), 'kinds' => $db->column('SELECT kind FROM {plugin_incidents} ORDER BY id'), 'action' => Data::toStr($db->value('SELECT action_taken FROM {plugin_incidents} ORDER BY id LIMIT 1'))];
    }

    private function recovered(string $kinds): void
    {
        $s = self::state();
        self::assertSame(self::$good, $s['active'], 'voltou à versão boa');
        self::assertSame('probation', $s['status']);
        self::assertCount(1, $s['kinds'], json_encode($s) ?: '');
        self::assertMatchesRegularExpression('/^(' . $kinds . ')$/', Data::toStr($s['kinds'][0]));
        self::assertSame('reverted', $s['action']);
        self::assertSame(200, self::$server->get('/')['status']);
        self::assertSame('ok', self::$server->get('/teste')['body']);
        self::assertStringContainsString('caixa boa', self::$server->get('/com-bloco/')['body']);
    }

    /** @return array<string, array{string, string}> */
    public static function defects(): array
    {
        return self::DEFECTS;
    }

    #[DataProvider('defects')]
    public function testInARoute(string $code, string $kinds): void
    {
        $slow = str_contains($code, 'sleep');
        $this->force(self::files(route: $slow ? 'sleep(21);' : $code));
        self::assertSame(200, self::$server->get('/')['status'], 'o resto do site nem percebe');
        $first = self::$server->get('/teste');
        if (!str_contains($code, 'posix_kill')) {
            // O LiteSpeed repete sozinho o pedido de um processo que morreu, e aí já vem a página boa.
            // Esperar não gasta o limite do PHP comum, mas gasta o do PHP com threads, que conta o relógio.
            self::assertContains($first['body'] === 'ok', $slow ? [true, false] : [false]);
        }
        if ($first['body'] !== 'ok' && !str_contains($code, 'posix_kill') && !str_contains($code, 'ob_end_clean')) {
            self::assertSame(302, $first['status'], 'quem visita é mandado para o mesmo endereço, já com a versão boa');
        }
        $second = self::$server->get('/teste');
        self::assertSame([200, 'ok'], [$second['status'], $second['body']]);
        $this->recovered($kinds);
    }

    #[DataProvider('defects')]
    public function testInABlockOfAPage(string $code, string $kinds): void
    {
        $this->force(self::files(component: $code));
        self::$server->get('/com-bloco/');
        $second = self::$server->get('/com-bloco/');
        self::assertSame(200, $second['status']);
        self::assertStringContainsString('caixa boa', $second['body']);
        self::assertStringContainsString('Texto da casa.', $second['body']);
        $this->recovered($kinds);
    }

    #[DataProvider('defects')]
    public function testWhileLoading(string $code, string $kinds): void
    {
        if (str_contains($code, '$site')) {
            self::markTestSkipped('Só existe com o plugin já carregado.');
        }
        $this->force(self::files(register: $code));
        self::$server->get('/com-bloco/');
        self::assertSame(200, self::$server->get('/com-bloco/')['status']);
        $this->recovered($kinds);
    }

    #[DataProvider('defects')]
    public function testInATool(string $code, string $kinds): void
    {
        if (str_contains($code, 'sleep')) {
            self::markTestSkipped('O limite das ferramentas é de 30 segundos; a espera já é testada nos outros pontos.');
        }
        $this->force(self::files(tool: $code));
        $first = self::mcp('teste_ping');
        if (!str_contains($code, 'posix_kill') && !str_contains($code, 'ob_end_clean')) {
            self::assertStringContainsString('plugin', json_encode($first) ?: '', 'o agente sabe de quem foi a falha');
        }
        $again = self::mcp('teste_ping');
        self::assertTrue(Data::bool($again, 'result.structuredContent.pong'), json_encode($again) ?: '');
        // As ferramentas do núcleo não dependem dos plugins.
        self::assertArrayHasKey('result', self::mcp('site_overview'));
        $this->recovered($kinds);
    }

    public function testHealthyPluginIsNotBlamedForInterruptedRequests(): void
    {
        $id = $this->force(self::files(route: 'usleep(300_000);', component: 'usleep(300_000);'));
        for ($i = 0; $i < 3; ++$i) {
            // Quem desiste no meio deixa um processo trabalhando ao lado dos outros.
            self::$server->together(array_fill(0, 6, '/com-bloco/'), 150);
            foreach (self::$server->together([...array_fill(0, 6, '/com-bloco/'), ...array_fill(0, 6, '/teste')]) as $r) {
                self::assertSame(200, $r['status']);
            }
        }
        $s = self::state();
        self::assertSame([$id, 'probation', []], [$s['active'], $s['status'], $s['kinds']]);
    }

    #[DataProvider('crowd')]
    public function testManyVisitsAtTheMomentOfTheDefect(string $code): void
    {
        $this->force(self::files(component: $code));
        $r = self::$server->together(array_fill(0, 8, '/com-bloco/'));
        $down = count(array_filter($r, static fn (array $x): bool => $x['status'] !== 200));
        $s = self::state();
        self::assertSame(self::$good, $s['active'], 'a versão boa não é culpada pelas requisições que já estavam no meio');
        self::assertSame(1, self::$site->get(Db::class)->int("SELECT COUNT(*) FROM {plugin_incidents} WHERE action_taken = 'reverted'"));
        self::assertSame(0, $down, 'quem só visita recebe a página da versão anterior');
        foreach (self::$server->together(array_fill(0, 8, '/com-bloco/')) as $x) {
            self::assertStringContainsString('caixa boa', $x['body']);
        }
    }

    /** @return array<string, array{string}> */
    public static function crowd(): array
    {
        return ['exit' => ['usleep(200_000); exit;'], 'memória' => ['usleep(200_000); $x = []; while (true) { $x[] = str_repeat("x", 1_000_000); }'], 'exceção' => ['usleep(200_000); throw new \\RuntimeException("defeito");']];
    }

    public function testWarningsRevertOnlyWithoutRehearsal(): void
    {
        $id = $this->force(self::files(route: '$x = []; $y = $x["nada"];'));
        self::assertSame('ok', self::$server->get('/teste')['body']);
        self::assertSame([$id, []], [self::state()['active'], self::state()['kinds']]);
        self::$site->get(Db::class)->exec('UPDATE {plugins} SET strict = 1');
        self::assertSame('ok', self::$server->get('/teste')['body'], 'o visitante recebe a resposta mesmo assim');
        $this->recovered('fatal');
    }

    public function testStablePluginToleratesIsolatedFailuresInItsOwnRoutes(): void
    {
        $id = $this->force(self::files(route: 'exit;'), true);
        for ($i = 0; $i < 2; ++$i) {
            self::assertSame(500, self::$server->get('/teste')['status']);
        }
        self::assertSame([$id, 'active'], [self::state()['active'], self::state()['status']]);
        self::$server->get('/teste');
        self::assertSame(self::$good, self::state()['active'], 'na terceira falha seguida, sai');
        self::assertSame('ok', self::$server->get('/teste')['body']);

        // Uma exceção comum em rota de versão estável fica só registrada.
        $id = $this->force(self::files(route: 'throw new \\RuntimeException("rara");'), true);
        for ($i = 0; $i < 4; ++$i) {
            self::assertSame(500, self::$server->get('/teste')['status']);
        }
        self::assertSame($id, self::state()['active']);
        self::assertSame(4, self::$site->get(Db::class)->int('SELECT SUM(times) FROM {plugin_incidents}'));
        self::assertCount(1, self::state()['kinds']);
    }

    /** @return array<string, mixed> */
    private static function mcp(string $tool): array
    {
        $r = self::$server->request('POST', '/mcp', Json::encode(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => new \stdClass()]]), ['Authorization' => 'Bearer ' . self::$token, 'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-11-25', 'X-Forwarded-Proto' => 'https']);

        return Json::map(preg_match('/^data: (.+)$/m', $r['body'], $m) === 1 ? $m[1] : $r['body']);
    }
}
