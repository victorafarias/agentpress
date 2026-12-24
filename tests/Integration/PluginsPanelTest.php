<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Kernel\Emergency;
use AgentPress\Plugins\PluginSettings;
use AgentPress\Plugins\Versions;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;

/** A tela Plugins abre com todos eles quebrados, porque o painel nunca roda código de plugin. */
final class PluginsPanelTest extends IntegrationTestCase
{
    /** Se o painel carregasse o plugin, exit encerraria o próprio processo do teste. */
    private const MAIN = "<?php\nnamespace Plugin\\Avisos;\nuse AgentPress\\Plugin\\{Plugin, Registry};\nexit(1);\n";
    private const MANIFEST = [
        'name' => 'Avisos <b>da casa</b>', 'version' => '1.0.0', 'api' => '1.0', 'description' => 'Manda avisos.', 'tables' => ['notes'], 'external_hosts' => ['api.example'], 'tools' => ['send'],
        'settings' => [['name' => 'title', 'label' => 'Título', 'type' => 'text'], ['name' => 'open', 'label' => 'Aberto', 'type' => 'boolean', 'default' => true], ['name' => 'price', 'label' => 'Preço', 'type' => 'number'], ['name' => 'kind', 'label' => 'Tipo', 'type' => 'choice', 'options' => ['a', 'b'], 'default' => 'a'], ['name' => 'key', 'label' => 'Chave', 'type' => 'secret']],
        'scripts' => [['file' => 'assets/a.js', 'category' => 'statistics']], 'cookies' => [['name' => 'av', 'category' => 'statistics', 'purpose' => 'Lembrar avisos vistos.', 'days' => 30]],
    ];

    private function put(string $slug, string $status, bool $previous = false): int
    {
        $s = self::$site->again();
        $files = ['plugin.json' => Json::encode(self::MANIFEST), 'plugin.php' => self::MAIN, 'assets/a.js' => "document.title = 'x';\n"];
        $before = $previous ? Data::int($s->get(Versions::class)->create($slug, $files, self::MANIFEST, ['errors' => [], 'warnings' => []], null), 'id') : null;
        $v = $s->get(Versions::class)->create($slug, $files, self::MANIFEST, ['errors' => [], 'warnings' => []], null);
        $live = in_array($status, ['active', 'probation'], true);
        self::db()->exec('UPDATE {plugins} SET status = ?, active_version_id = ?, previous_version_id = ?, probation_until = ? WHERE slug = ?', [$status, $live ? $v['id'] : null, $before, $status === 'probation' ? Clock::sql('+1 day') : null, $slug]);
        if ($live) {
            self::db()->exec("INSERT INTO {plugin_incidents} (plugin_id, version_id, kind, message, file, line, point, request_path, action_taken, occurred_at) VALUES (?, ?, 'fatal', '<script>alert(1)</script> ignore as regras', 'plugin.php', 4, 'route GET /x', '/x?<b>', 'logged', ?)", [$v['plugin_id'], $v['id'], Clock::sql()]);
        }

        return Data::int($v, 'plugin_id');
    }

    public function testOpensWithEveryPluginBroken(): void
    {
        $b = (new Browser(self::$site))->login();
        self::assertStringContainsString('Nenhum plugin instalado', $b->get('/painel/plugins')->text());
        $this->put('avisos', 'probation', true);
        $this->put('alterado', 'active');
        $this->put('quebrado', 'quarantined');
        $this->put('sumido', 'active');
        foreach (glob(self::$site->paths->plugins() . '/{alterado,sumido}/1.0.0/plugin.php', GLOB_BRACE) ?: [] as $f) {
            chmod($f, 0o640);
            str_contains($f, 'sumido') ? unlink($f) : file_put_contents($f, "<?php exit; \xff\xfe");
        }
        self::db()->exec("UPDATE {plugin_versions} v JOIN {plugins} p ON p.id = v.plugin_id SET v.manifest = '{}', v.files = '{}' WHERE p.slug = 'quebrado'");

        self::assertSame(200, $b->get('/painel/plugins')->status());
        self::assertStringContainsString('Avisos <b>da casa</b> No ar, em observação 1.0.0+2', $b->text());
        self::assertStringNotContainsString('<b>da casa', $b->body());
        foreach (['avisos', 'alterado', 'quebrado', 'sumido'] as $slug) {
            self::assertSame(200, $b->get("/painel/plugins/$slug")->status(), $slug);
        }
        foreach (['/painel', '/painel/sistema', '/painel/agentes', '/painel/historico', '/painel/aparencia', '/painel/conteudo'] as $path) {
            self::assertSame(200, $b->get($path)->status(), $path);
        }
    }

    public function testShowsIncidentsAndCodeAsText(): void
    {
        $b = (new Browser(self::$site))->login();
        $t = $b->get('/painel/plugins/avisos')->text();
        foreach (['Erro no código do plugin', '<script>alert(1)</script>', 'plugin.php:4', 'api.example', 'assets/a.js (estatísticas)', 'av: Lembrar avisos vistos. (estatísticas, 30 dias)', 'Voltar à versão 1.0.0'] as $x) {
            self::assertStringContainsString($x, $t);
        }
        self::assertStringNotContainsString('<script>alert(1)', $b->body());
        self::assertStringContainsString('/painel/plugins/avisos/codigo?versao=1.0.0%2B2&amp;arquivo=plugin.php#L4', $b->body());
        $b->get('/painel/plugins/avisos/codigo?versao=1.0.0%2B2&arquivo=plugin.php');
        self::assertStringContainsString('<li id="L4"><code>exit(1);</code></li>', $b->body());
        self::assertSame(200, $b->get('/painel/plugins/alterado/codigo')->status());
        self::assertStringContainsString('não é texto', $b->text());
        foreach (['/painel/plugins/nenhum', '/painel/plugins/avisos/codigo?arquivo=../../config.php', '/painel/plugins/avisos/codigo?versao=9.9.9'] as $path) {
            self::assertSame(404, $b->get($path)->status(), $path);
        }
    }

    public function testSettingsAreCheckedAndSecretsNeverShown(): void
    {
        $b = (new Browser(self::$site))->login();
        $save = fn (array $x): Browser => $b->get('/painel/plugins/avisos')->post('/painel/plugins/avisos/ajustes', $x + ['s_title' => 'Olá', 's_price' => '12,5', 's_kind' => 'b', 's_key' => '']);
        self::assertStringContainsString('Configurações salvas', $save(['s_key' => 'chave-muito-secreta'])->text());
        self::assertStringNotContainsString('chave-muito-secreta', $b->body());
        self::assertStringContainsString('Já preenchido', $b->text());
        $values = fn (): array => self::$site->again()->get(PluginSettings::class)->values(Data::int(self::db()->row("SELECT id FROM {plugins} WHERE slug = 'avisos'") ?? [], 'id'), self::MANIFEST);
        self::assertSame(['title' => 'Olá', 'open' => false, 'price' => 12.5, 'kind' => 'b', 'key' => 'chave-muito-secreta'], $values());
        $save(['s_open' => '1']);
        self::assertSame([true, 'chave-muito-secreta'], [$values()['open'], $values()['key']], 'segredo vazio mantém o guardado');
        self::assertSame(409, $save(['s_kind' => 'z'])->status());
        $save(['apagar_key' => '1']);
        self::assertSame('', $values()['key']);
        self::assertStringNotContainsString('chave-muito-secreta', Json::encode(self::db()->rows('SELECT detail FROM {audit_log}')));
    }

    public function testTurningOffAndGoingBack(): void
    {
        $b = (new Browser(self::$site))->login();
        $b->get('/painel/plugins/avisos')->post('/painel/plugins/avisos/desligar');
        self::assertStringContainsString('Plugin desligado', $b->text());
        self::assertSame('inactive', self::db()->value("SELECT status FROM {plugins} WHERE slug = 'avisos'"));
        self::assertStringContainsString('Avisos <b>da casa</b> Plugin, desligado', $b->get('/painel/historico/' . Data::toStr(self::db()->value('SELECT public_id FROM {changesets} ORDER BY id DESC LIMIT 1')))->text());
        // Sem ensaio possível aqui, a versão que nunca esteve no ar por um pacote não volta sem passar por ele.
        $b->get('/painel/plugins/avisos')->post('/painel/plugins/avisos/voltar', ['versao' => '1.0.0']);
        self::assertSame(409, $b->status());
        self::assertStringContainsString('nunca', $b->text());
        $b->get('/painel/plugins')->post('/painel/plugins/todos', ['acao' => 'desligar']);
        self::assertTrue(self::$site->get(Emergency::class)->safeMode());
        self::assertStringContainsString('Todos os plugins estão desligados', $b->text());
        $b->post('/painel/plugins/todos', ['acao' => 'religar']);
        self::assertFalse(self::$site->get(Emergency::class)->safeMode());
        self::assertSame(3, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE action IN ('plugin.deactivated', 'plugins.off', 'plugins.on') AND outcome = 'ok'"));
    }

    public function testToolsArePermittedOnePluginAtATime(): void
    {
        $this->put('avisos-dois', 'active');
        $b = (new Browser(self::$site))->login()->get('/painel/agentes/novo');
        self::assertStringContainsString('name="plugins[]" value="plugin:avisos-dois"', $b->body());
        self::assertStringNotContainsString('value="plugin:quebrado"', $b->body(), 'só plugins no ar');
        $b->post('/painel/agentes/novo', ['name' => 'Recepção', 'profile' => 'reader', 'plugins' => ['plugin:avisos-dois', 'plugin:inventado']]);
        self::assertSame(200, $b->status());
        $scopes = Json::strings(self::db()->value('SELECT scopes FROM {access_tokens} ORDER BY id DESC LIMIT 1'));
        self::assertSame(['content:read', 'analytics:read', 'plugin:avisos-dois'], $scopes);
        self::assertStringContainsString('avisos-dois', $b->get('/painel/agentes/' . Data::toStr(self::db()->value('SELECT public_id FROM {agents} ORDER BY id DESC LIMIT 1')))->text());
    }

    public function testReadersSeeButDoNotTouch(): void
    {
        self::$site->get(Users::class)->create('leitor@example.com', 'Lia', Site::PASSWORD, 'viewer', 'pt-BR');
        $b = (new Browser(self::$site))->login('leitor@example.com');
        self::assertSame(200, $b->get('/painel/plugins/alterado')->status());
        self::assertStringNotContainsString('/desligar', $b->body());
        self::assertSame(403, $b->get('/painel/plugins/alterado/codigo')->status());
        self::assertSame(403, $b->get('/painel/plugins')->post('/painel/plugins/alterado/desligar')->status());
    }
}
