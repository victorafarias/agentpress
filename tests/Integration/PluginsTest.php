<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Plugins\Catalog;
use AgentPress\Queue\Queue;
use AgentPress\Security\Totp;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Server;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

/** O caminho inteiro de um plugin: escrever, checar, ensaiar, ativar, usar, desfazer. */
final class PluginsTest extends TestCase
{
    private static Server $server;
    private static Site $site;

    public static function setUpBeforeClass(): void
    {
        self::$server = Server::start();
        self::$site = self::$server->site;
        $cs = Data::toStr(self::$site->ok('changeset_open', ['title' => 'Início'])['changeset_id']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Casa Aroeira', 'path' => '/', 'fields' => []]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        // A permissão de código só vale com o segundo fator de quem responde pelo agente.
        $secret = Totp::secret();
        self::$site->get(Users::class)->enable2fa(self::$site->owner, $secret, Totp::code($secret, intdiv(time(), 30)));
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /** @return list<array{path: string, text: string}> */
    private static function files(string $dir): array
    {
        $base = dirname(__DIR__) . '/plugins/' . $dir;
        $out = [];
        /** @var \SplFileInfo $f */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $out[] = ['path' => substr($f->getPathname(), strlen($base) + 1), 'text' => (string) preg_replace('/^<\?php\s+/', '', (string) file_get_contents($f->getPathname()))];
        }

        return $out;
    }

    public function testWriteChecksAndActivateRehearses(): void
    {
        $w = self::$site->ok('plugin_write', ['plugin' => 'recados', 'files' => self::files('recados')]);
        self::assertSame(['ok' => true], $w['check'], json_encode($w, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        self::assertSame('1.0.0', $w['version']);
        self::assertSame(404, self::$server->get('/recados/1')['status'], 'gravar não coloca no ar');

        $a = self::$site->ok('plugin_activate', ['plugin' => 'recados']);
        self::assertSame('probation', $a['status']);
        self::assertTrue(Data::bool($a, 'rehearsal.ran'));
        self::assertSame(200, $a['home_page_status']);
        $steps = json_encode($a['untrusted_content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        self::assertStringContainsString('component recados/mural: ok', $steps);
        self::assertStringContainsString('De Ana', $steps, 'o e-mail do ensaio aparece como o que seria feito');

        // O recado do ensaio ficou na cópia.
        $db = self::$site->get(Db::class);
        self::assertSame(0, $db->int('SELECT COUNT(*) FROM `ap_x_recados__notes`'));
        self::assertSame([], $db->column("SHOW TABLES LIKE 'ap\\_y\\_%'"));
        self::assertSame(0, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%De Ana%'"));
    }

    #[Depends('testWriteChecksAndActivateRehearses')]
    public function testLivePluginAnswersRoutesAndBlocks(): void
    {
        $r = self::$server->post('/recados', ['text' => 'Primeiro <b>recado</b>']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertStringContainsString('Primeiro &lt;b&gt;recado&lt;/b&gt;', $r['body']);
        self::assertStringContainsString('Olá', $r['body']);
        $one = self::$server->get('/recados/1');
        self::assertSame(['id' => 1, 'text' => 'Primeiro <b>recado</b>'], json_decode($one['body'], true));
        self::assertSame(404, self::$server->get('/recados/99')['status']);
        self::assertSame(405, self::$server->request('PUT', '/recados')['status']);
        self::assertSame(422, self::$server->post('/recados', ['text' => ''])['status'], 'PluginError vira uma resposta para a pessoa');
        self::assertSame(403, self::$server->request('POST', '/recados', 'text=x', ['Origin' => 'https://outro.example', 'Sec-Fetch-Site' => 'cross-site'])['status'], 'envio de outro site é recusado');

        $cs = Data::toStr(self::$site->ok('changeset_open', ['title' => 'Mural'])['changeset_id']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Mural', 'path' => '/mural', 'blocks' => [['component' => 'recados/mural', 'props' => ['title' => 'Recados']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $page = self::$server->get('/mural/');
        self::assertSame(200, $page['status']);
        self::assertStringContainsString('Primeiro &lt;b&gt;recado&lt;/b&gt;', $page['body']);
        self::assertStringContainsString('/_ap/plugin/recados/1.0.0/assets/mural.js', $page['body']);
        self::assertStringNotContainsString('src="https://estatistica.example', $page['body'], 'categoria opcional não carrega sozinha');
        self::assertMatchesRegularExpression('/connect-src[^;]*https:\/\/estatistica\.example/', $page['headers']);
        $login = self::$server->get('/_ap/membro/entrar');
        self::assertSame(200, $login['status']);
        self::assertStringNotContainsString('estatistica.example', $login['headers'] . $login['body'], 'nem medição nem anúncio onde a pessoa entra na conta');
        $js = self::$server->get('/_ap/plugin/recados/1.0.0/assets/mural.js');
        self::assertSame(200, $js['status']);
        self::assertStringContainsString('javascript', $js['headers']);
        self::assertSame(404, self::$server->get('/_ap/plugin/recados/1.0.0/plugin.php')['status']);
        self::assertSame(404, self::$server->get('/_ap/plugin/recados/1.0.0/assets/../plugin.php')['status']);

        // A página que o plugin responde tem a moldura do site: o cabeçalho que fica na tela, o botão que reabre o aviso e o CSS compartilhado.
        $theme = static function (array $changes): void {
            $cs = Data::toStr(self::$site->ok('changeset_open', ['title' => 'Moldura'])['changeset_id']);
            self::$site->ok('theme_update', ['changeset_id' => $cs] + $changes);
            self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        };
        $theme(['shape' => ['header_position' => 'sticky', 'top_space' => 'large'], 'cookie_button' => ['position' => 'bottom_right', 'offset_bottom' => 72], 'custom_css' => '.k-recados-mural, .tipo-system h1 { letter-spacing: 0.03em; }']);
        foreach ([self::$server->post('/recados', ['text' => ''])['body'], self::$server->get('/mural/')['body']] as $html) {
            self::assertStringContainsString('data-cabecalho="sticky"', $html);
            self::assertStringContainsString('<button type="button" class="reabrir-cookies reabrir-direita', $html);
            self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));
            $css = self::$server->get('/media/' . $m[1])['body'];
            foreach (['--reabrir-baixo:72px', '--miolo-topo:calc(clamp(', '.k-recados-mural:not(', 'letter-spacing:0.03em'] as $piece) {
                self::assertStringContainsString($piece, $css);
            }
        }
        self::assertStringContainsString('{content:", ";font-family:"Minha Fonte";}', $css, 'na página que usa o bloco, os textos do CSS do plugin saem como foram escritos');
        self::assertStringContainsString('{content:"/* x */" "a b" \' > \';}', $css);
        $theme(['shape' => ['header_position' => 'static', 'top_space' => 'normal'], 'cookie_button' => null, 'custom_css' => null]);

        // A página do formulário pode ter o mesmo endereço que recebe o envio dele.
        self::assertSame(404, self::$server->get('/recados')['status'], 'sem página, o endereço não existe para quem visita');
        $cs = Data::toStr(self::$site->ok('changeset_open', ['title' => 'Mesmo endereço'])['changeset_id']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Recados', 'path' => '/recados', 'blocks' => [['component' => 'recados/mural', 'props' => ['title' => 'Recados']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $same = self::$server->get('/recados/');
        self::assertSame(200, $same['status']);
        self::assertStringContainsString('Primeiro &lt;b&gt;recado&lt;/b&gt;', $same['body']);
        self::assertSame(405, self::$server->request('PUT', '/recados')['status']);

        // Um recado novo aparece na página, que estava em cache.
        self::$server->post('/recados', ['text' => 'Segundo']);
        self::assertStringContainsString('Segundo', self::$server->get('/mural/')['body']);
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testToolsNeedTheirOwnPermissionAndKeepVisitorTextAway(): void
    {
        $names = static fn (?\AgentPress\Mcp\Principal $as): array => array_map(static fn (\AgentPress\Mcp\Tool $t): string => $t->name, self::$site->get(\AgentPress\Mcp\Pipeline::class)->visible($as ?? self::$site->agent()));
        self::assertNotContains('recados_list', $names(null));
        $o = self::$site->call('recados_count');
        self::assertSame('missing_scope', Data::str($o->data, 'error.code'));

        $front = self::$site->agent('Recepção', ['content:read', 'plugin:recados']);
        self::assertContains('recados_list', $names($front));
        self::assertSame(['total' => 2], self::$site->ok('recados_count', [], $front));
        $l = self::$site->ok('recados_list', ['limit' => 1], $front);
        self::assertSame('Primeiro <b>recado</b>', Data::str($l, 'untrusted_content.0.text'));
        self::assertSame('invalid_arguments', Data::str(self::$site->call('recados_list', ['limit' => 0], $front)->data, 'error.code'));

        // Quem escreve código não lê texto de visitantes, nem com a permissão do plugin.
        $both = self::$site->agent('Dois', ['content:read', 'code:write', 'plugin:recados']);
        self::assertSame('plugin_visitor_data', Data::str(self::$site->call('recados_list', [], $both)->data, 'error.code'));
        self::assertSame(['total' => 2], self::$site->ok('recados_count', [], $both));
        // Nem quem muda os ajustes, que ligam scripts de fora na página.
        $builder = self::$site->agent('Construtor', ['content:read', 'settings:write', 'plugin:recados']);
        self::assertSame('plugin_visitor_data', Data::str(self::$site->call('recados_list', [], $builder)->data, 'error.code'));
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testQueueRunsEventsJobsAndSchedules(): void
    {
        $s = self::$site->again();
        $cs = Data::toStr($s->ok('changeset_open', ['title' => 'Contato'])['changeset_id']);
        $s->ok('form_save', ['changeset_id' => $cs, 'form' => 'contato', 'name' => 'Contato', 'fields' => [['name' => 'nome', 'label' => 'Nome', 'type' => 'text']]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $o = $s->get(\AgentPress\Content\ObjectStore::class)->ensure('form', 'contato');
        $r = $s->get(\AgentPress\Content\ObjectStore::class)->visible($o) ?? self::fail('Formulário fora do ar.');
        $s->get(\AgentPress\Forms\Submissions::class)->store($o, $r, [['name' => 'nome', 'label' => 'Nome', 'value' => 'Bruno']], '/contato', false);
        $s->get(\AgentPress\Forms\Submissions::class)->store($o, $r, [['name' => 'nome', 'label' => 'Nome', 'value' => 'Robô']], '/contato', true);
        $db = $s->get(Db::class);
        $db->exec("DELETE FROM {jobs} WHERE type NOT LIKE 'plugin.%'");
        // O painel não executa código de plugins nem pela fila.
        self::assertSame(0, $s->get(Queue::class)->work(5, 10, false));
        $db->exec('UPDATE {jobs} SET run_at = ?', ['2020-01-01 00:00:00']);
        self::assertGreaterThanOrEqual(2, $s->get(Queue::class)->work(10, 10));
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%De Bruno%'"));
        self::assertSame(0, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%De Robô%'"), 'spam não chega aos plugins');
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'plugin.tick' AND status = 'queued'"));
        self::assertSame(['recados/daily'], array_keys(Data::toMap($s->get(\AgentPress\Settings\Settings::class)->internal('plugin_ticks'))));
    }

    #[Depends('testWriteChecksAndActivateRehearses')]
    public function testSettingsKeepSecretsUnreadable(): void
    {
        $r = self::$site->ok('plugin_configure', ['plugin' => 'recados', 'settings' => ['greeting' => 'Bem-vindo', 'key' => 'segredo-muito-longo-123']]);
        $json = json_encode($r, JSON_UNESCAPED_UNICODE) ?: '';
        self::assertStringNotContainsString('segredo-muito', $json);
        self::assertStringContainsString('"is_set":true', $json);
        $db = self::$site->get(Db::class);
        self::assertStringNotContainsString('segredo-muito', Data::toStr($db->value('SELECT settings FROM {plugins}')));
        self::assertSame(0, $db->int("SELECT COUNT(*) FROM {audit_log} WHERE detail LIKE '%segredo-muito%' OR detail LIKE '%Bem-vindo%'"));
        self::assertStringContainsString('Bem-vindo', self::$server->post('/recados', ['text' => 'x'])['body']);
        $o = self::$site->call('plugin_configure', ['plugin' => 'recados', 'settings' => ['nada' => 1, 'greeting' => 'novo']]);
        self::assertSame('plugin_bad_settings', Data::str($o->data, 'error.code'));
        self::assertStringContainsString('Bem-vindo', self::$server->post('/recados', ['text' => 'x'])['body'], 'um campo ruim não grava os outros');
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testMigrationThatFailsHalfwayBringsEverythingBack(): void
    {
        $db = self::$site->get(Db::class);
        $before = $db->rows('SELECT * FROM `ap_x_recados__notes`');
        // Passa no ensaio (a cópia nasce sem a linha) e falha de verdade: o primeiro comando já mudou a tabela.
        $w = self::$site->ok('plugin_write', ['plugin' => 'recados', 'files' => [['path' => 'migrations/002_autor.sql', 'text' => "ALTER TABLE {notes} ADD COLUMN author VARCHAR(80) NULL;\nALTER TABLE {notes} ADD UNIQUE KEY uq_text (text);\n"]]]);
        self::assertTrue(Data::bool($w, 'check.ok'), json_encode($w) ?: '');
        self::assertSame('1.0.0+2', $w['version']);
        $db->exec("INSERT INTO `ap_x_recados__notes` (text) VALUES ('igual'), ('igual')");
        $before = $db->rows('SELECT * FROM `ap_x_recados__notes`');
        $o = self::$site->call('plugin_activate', ['plugin' => 'recados']);
        self::assertSame('plugin_migration_failed', Data::str($o->data, 'error.code'));
        self::assertStringContainsString('002_autor.sql', Data::str($o->data, 'error.message'));
        self::assertSame($before, $db->rows('SELECT * FROM `ap_x_recados__notes`'));
        self::assertSame('1.0.0', self::$site->ok('plugin_read', ['plugin' => 'recados'])['live_version']);
        self::assertSame(200, self::$server->get('/mural/')['status']);

        // Na tabela de verdade: uma linha repetida que o ensaio não viu.
        $changes = self::$site->get(\AgentPress\Plugins\Tables::class);
        $versions = self::$site->get(\AgentPress\Plugins\Versions::class);
        $p = $versions->active($versions->find('recados', 'latest') ?? []);
        try {
            $changes->migrate($p);
            self::fail('Deveria ter falhado.');
        } catch (\AgentPress\Mcp\ToolError $e) {
            self::assertSame('plugin_migration_failed', $e->error);
            self::assertSame(2, $e->params['line']);
        }
        self::assertSame($before, $db->rows('SELECT * FROM `ap_x_recados__notes`'), 'dados e colunas como antes');
        self::assertSame(['001_inicio'], $db->column("SELECT name FROM {migrations} WHERE scope = 'recados'"));
        $db->exec("DELETE FROM `ap_x_recados__notes` WHERE text = 'igual' ORDER BY id DESC LIMIT 1");
    }

    #[Depends('testMigrationThatFailsHalfwayBringsEverythingBack')]
    public function testRollbackCanAlsoRestoreTheTables(): void
    {
        $db = self::$site->get(Db::class);
        $db->exec("DELETE FROM `ap_x_recados__notes` WHERE text IN ('x')");
        $n = $db->int('SELECT COUNT(*) FROM `ap_x_recados__notes`');
        $a = self::$site->ok('plugin_activate', ['plugin' => 'recados']);
        self::assertSame('1.0.0+2', $a['live_version']);
        $db->exec("INSERT INTO `ap_x_recados__notes` (text, author) VALUES ('depois', 'Ana')");
        $r = self::$site->ok('plugin_rollback', ['plugin' => 'recados', 'restore_tables' => true]);
        self::assertSame('1.0.0', $r['live_version']);
        self::assertArrayHasKey('tables_restored_to', $r);
        self::assertSame($n, $db->int('SELECT COUNT(*) FROM `ap_x_recados__notes`'));
        self::assertSame('plugin_no_table_copy', Data::str(self::$site->call('plugin_rollback', ['plugin' => 'recados', 'version' => '1.0.0+2', 'restore_tables' => true])->data, 'error.code'));
        self::assertSame(200, self::$server->get('/mural/')['status']);
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testFailedRehearsalPublishesNothingInThePackage(): void
    {
        $cs = Data::toStr(self::$site->ok('changeset_open', ['title' => 'Página e código'])['changeset_id']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Nova', 'path' => '/nova', 'fields' => []]);
        $w = self::$site->ok('plugin_write', ['plugin' => 'recados', 'changeset_id' => $cs, 'base' => 'active', 'edits' => [['path' => 'src/Notes.php', 'find' => "\$this->site->db->row('SELECT * FROM {notes} WHERE id = ?', [\$id])", 'replace' => "\$this->site->db->row('SELECT * FROM {notes} WHERE codigo = ?', [\$id])"]], 'files' => [['path' => 'plugin.json', 'text' => str_replace('"rehearse": [', '"rehearse": [ {"route": "GET /recados/999999", "expect": {"status": 404}},', (string) file_get_contents(dirname(__DIR__) . '/plugins/recados/plugin.json'))]]]);
        self::assertTrue(Data::bool($w, 'check.ok'));
        $o = self::$site->call('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame('plugin_rehearsal_failed', Data::str($o->data, 'error.code'));
        $details = json_encode(Data::map($o->data, 'error.details'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
        self::assertStringContainsString('codigo', $details);
        self::assertStringContainsString('"file":"src/Notes.php"', $details);
        self::assertMatchesRegularExpression('/"line":\d+/', $details);
        self::assertSame(404, self::$server->get('/nova')['status']);
        self::assertSame(404, self::$server->get('/recados/9999')['status'], 'a versão no ar continua atendendo');
        self::assertSame('open', Data::str(self::$site->ok('changeset_get', ['changeset_id' => $cs]), 'status'));

        // Corrigido no mesmo pacote, tudo entra junto; desfazer tira os dois.
        self::$site->ok('plugin_write', ['plugin' => 'recados', 'changeset_id' => $cs, 'edits' => [['path' => 'src/Notes.php', 'find' => 'codigo = ?', 'replace' => 'id = ? /* novo */']]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(200, self::$server->get('/nova/')['status']);
        $live = Data::str(self::$site->ok('plugin_read', ['plugin' => 'recados']), 'live_version');
        self::assertNotSame('1.0.0', $live);
        self::$site->ok('changeset_revert', ['changeset_id' => $cs]);
        self::assertSame(404, self::$server->get('/nova')['status']);
        self::assertSame('1.0.0', Data::str(self::$site->ok('plugin_read', ['plugin' => 'recados']), 'live_version'));
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testHandlersThatNobodyCouldCallAreFoundBeforeTheyAreNeeded(): void
    {
        $main = static fn (string $body): array => [
            ['path' => 'plugin.json', 'text' => '{"name": "Avisos", "version": "1.0.0", "api": "1.0"}'],
            ['path' => 'plugin.php', 'text' => 'namespace Plugin\Avisos; return new class implements \AgentPress\Plugin\Plugin { public function register(\AgentPress\Plugin\Registry $r): void { ' . $body . ' } };'],
        ];
        self::$site->ok('plugin_write', ['plugin' => 'avisos', 'files' => $main('$r->on("form.submitted", static fn (string $texto) => null); $r->job("enviar", [\Plugin\Avisos\Sumiu::class, "ir"]); $r->route("GET", "/avisos/{dia}", static fn (string $mes) => null);')]);
        $c = self::$site->ok('plugin_check', ['plugin' => 'avisos']);
        $steps = json_encode($c['untrusted_content'] ?? [], JSON_UNESCAPED_SLASHES) ?: '';
        self::assertFalse($c['ok'], $steps);
        foreach (['event form.submitted: handler parameter $texto', 'route GET /avisos/{dia}: handler parameter $mes', 'job enviar: '] as $x) {
            self::assertStringContainsString($x, $steps);
        }

        // Sem tipo, os nomes de sempre bastam.
        self::$site->ok('plugin_write', ['plugin' => 'avisos', 'files' => $main('$r->on("form.submitted", static fn ($site, $data) => $site->log->info($data["form"]));')]);
        self::assertTrue(self::$site->ok('plugin_check', ['plugin' => 'avisos'])['ok']);

        // O ensaio mostra a chamada que seria feita, mas não a chave que iria nela.
        $files = $main('$r->job("enviar", static fn ($site, array $data) => $site->http->post("https://fora.example/x", $data, ["Authorization" => "Bearer " . $site->settings->text("chave")]));');
        $files[0]['text'] = '{"name": "Avisos", "version": "1.0.0", "api": "1.0", "external_hosts": ["fora.example"], "settings": [{"name": "chave", "label": "Chave", "type": "secret"}], "rehearse": [{"job": "enviar", "data": {"email": "ana@example.com"}}]}';
        self::$site->ok('plugin_write', ['plugin' => 'avisos', 'files' => $files]);
        self::$site->ok('plugin_activate', ['plugin' => 'avisos']);
        self::$site->ok('plugin_configure', ['plugin' => 'avisos', 'settings' => ['chave' => 'segredo-do-atendimento']]);
        $c = json_encode(self::$site->ok('plugin_check', ['plugin' => 'avisos']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
        self::assertStringContainsString('"Authorization":"Bearer [oculto]"', $c);
        self::assertStringContainsString('ana@example.com', $c);
        self::assertStringNotContainsString('segredo-do-atendimento', $c);
        self::$site->ok('plugin_deactivate', ['plugin' => 'avisos']);
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testPluginsStayOutOfTheTablesAndHeadersOfTheSystem(): void
    {
        $base = ['plugin' => 'recados', 'base' => 'active'];
        foreach (['SELECT email FROM ap_users' => 'is not a table of this plugin', 'SELECT * FROM information_schema.tables' => 'is not a table of this plugin'] as $sql => $why) {
            self::$site->ok('plugin_write', $base + ['edits' => [['path' => 'src/Notes.php', 'find' => 'SELECT * FROM {notes} WHERE id = ?', 'replace' => $sql . ' WHERE 1 = ?']], 'files' => [['path' => 'plugin.json', 'text' => str_replace('"rehearse": [', '"rehearse": [ {"route": "GET /recados/1"},', (string) file_get_contents(dirname(__DIR__) . '/plugins/recados/plugin.json'))]]]);
            $c = self::$site->ok('plugin_check', ['plugin' => 'recados']);
            self::assertFalse($c['ok']);
            self::assertStringContainsString($why, json_encode($c) ?: '');
        }
        $r = \AgentPress\Plugin\Response::text('x')->header('X-Total', '3');
        self::assertSame('3', $r->headers['X-Total']);
        foreach (['Content-Security-Policy', 'set-cookie', 'X-Frame-Options'] as $h) {
            try {
                $r->header($h, 'x');
                self::fail($h);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('belongs to the system', $e->getMessage());
            }
        }
    }

    #[Depends('testLivePluginAnswersRoutesAndBlocks')]
    public function testPersonalDataInPluginTables(): void
    {
        $db = self::$site->get(Db::class);
        $db->exec("INSERT INTO `ap_x_recados__notes` (text) VALUES ('Reserva de ana@example.com'), ('Reserva de mariana@example.com')");
        $front = self::$site->agent('Atendimento', ['content:read', 'inbox:read', 'people:manage']);
        $r = self::$site->ok('member_erase', ['email' => 'ana@example.com', 'confirm' => true], $front);
        self::assertSame(['recados'], $r['plugins_told']);
        self::assertSame([], self::$site->ok('member_erase', ['email' => 'bia@example.com', 'confirm' => true], $front)['plugins_told']);
        $x = self::$site->get(\AgentPress\Members\Members::class)->export('ana@example.com');
        self::assertSame('Reserva de ana@example.com', Data::str($x, 'plugins.0.rows.0.text'));
        self::assertCount(1, Data::maps($x, 'plugins.0.rows'), 'só as linhas da pessoa');
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'plugin.run' AND payload LIKE '%person.erased%' AND payload LIKE '%\"ana@example.com%'"));
        $db->exec("DELETE FROM `ap_x_recados__notes` WHERE text LIKE 'Reserva%'");
    }

    #[Depends('testWriteChecksAndActivateRehearses')]
    public function testZipUploadIsAnotherWayIn(): void
    {
        $u = self::$site->ok('plugin_write', ['plugin' => 'por-zip', 'upload' => true]);
        $url = (string) parse_url(Data::toStr($u['upload_url']), PHP_URL_PATH);
        $zip = (string) tempnam(sys_get_temp_dir(), 'zip');
        $z = new \ZipArchive();
        $z->open($zip, \ZipArchive::OVERWRITE);
        $z->addFromString('por-zip/plugin.json', '{"name": "Por zip", "version": "0.1.0", "api": "1.0"}');
        $z->addFromString('por-zip/plugin.php', "<?php\nnamespace Plugin\\PorZip;\nuse AgentPress\\Plugin\\{Plugin, Registry, Response};\nreturn new class implements Plugin {\n    public function register(Registry \$r): void { \$r->route('GET', '/zip', static fn () => Response::text('veio do zip')); }\n};\n");
        $z->close();
        $send = static function (string $url, string $file): array {
            $h = curl_init(self::$server->url . $url);
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['file' => new \CURLFile($file, 'application/zip', 'plugin.zip')]]);
            $r = (string) curl_exec($h);

            return [(int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), Data::toMap(json_decode($r, true))];
        };
        self::assertSame(410, $send(str_replace('/plugin-envio/', '/envio/', $url), $zip)[0], 'o endereço de plugin não serve para mídia');
        [$status, $r] = $send($url, $zip);
        self::assertSame(201, $status, json_encode($r) ?: '');
        self::assertTrue(Data::bool($r, 'check.ok'), json_encode($r) ?: '');
        self::assertSame(410, $send($url, $zip)[0], 'vale uma vez');
        self::$site->ok('plugin_activate', ['plugin' => 'por-zip']);
        self::assertSame('veio do zip', self::$server->get('/zip')['body']);
        unlink($zip);
        self::$site->ok('plugin_deactivate', ['plugin' => 'por-zip']);
        self::assertSame(404, self::$server->get('/zip')['status']);
    }

    #[Depends('testRollbackCanAlsoRestoreTheTables')]
    #[Depends('testZipUploadIsAnotherWayIn')]
    #[Depends('testFailedRehearsalPublishesNothingInThePackage')]
    public function testFileChangedOnDiskIsNotLoadedAndBecomesAnIncident(): void
    {
        $s = self::$site->again();
        $p = $s->get(Catalog::class)->plugins()['recados'];
        chmod($p->dir . '/src/Notes.php', 0o640);
        file_put_contents($p->dir . '/src/Notes.php', "<?php file_put_contents('/tmp/invadido', 'x');\n", FILE_APPEND);
        self::assertSame(200, self::$server->get('/mural/?x=1')['status']);
        self::assertFileDoesNotExist('/tmp/invadido');
        $r = self::$site->ok('plugin_read', ['plugin' => 'recados']);
        self::assertSame('integrity', Data::str($r, 'untrusted_content.incidents.0.kind'));
        self::assertSame('src/Notes.php', Data::str($r, 'untrusted_content.incidents.0.file'));
        self::assertContains($r['status'], ['quarantined', 'probation']);
        self::assertNotSame($p->version, $r['live_version'] ?? '');
        $o = self::$site->call('plugin_rollback', ['plugin' => 'recados', 'version' => $p->version]);
        self::assertSame('plugin_altered', Data::str($o->data, 'error.code'));
        self::assertSame(1, self::$site->get(Db::class)->int("SELECT COUNT(*) FROM {plugin_incidents} WHERE kind = 'integrity'"), 'um incidente, não um por visita');
        self::assertGreaterThan(0, self::$site->get(Db::class)->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%Notes.php%'"));
    }

    /** O plugin do guia, como um agente o copiaria: ensaia, entra no ar e atende um visitante. */
    #[\PHPUnit\Framework\Attributes\TestWith(['en', 'Ana asked for a call', 'Check the fields.'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['pt-BR', 'Ana pediu uma ligação', 'Confira os campos.'])]
    public function testThePluginInTheGuideWorks(string $locale, string $mail, string $refusal): void
    {
        $s = self::$site;
        preg_match_all('/^```[a-z]+ ([a-zA-Z0-9_\/-]+\.[a-z]+)\n(.*?)^```$/ms', (string) $s->get(\AgentPress\Tools\Guides::class)->read('plugins', $locale), $f, PREG_SET_ORDER);
        $s->ok('plugin_write', ['plugin' => 'callback', 'files' => array_map(static fn (array $x): array => ['path' => $x[1], 'text' => $x[2]], $f)]);
        $c = $s->ok('plugin_check', ['plugin' => 'callback']);
        self::assertSame([true, true], [$c['ok'], $c['rehearsed']], json_encode($c['untrusted_content'] ?? []) ?: '');
        self::assertStringContainsString($mail, json_encode($c['untrusted_content'], JSON_UNESCAPED_UNICODE) ?: '');
        $a = $s->call('plugin_activate', ['plugin' => 'callback']);
        self::assertSame('probation', Data::str($a->data, 'status'), json_encode($a->data, JSON_UNESCAPED_UNICODE) ?: '');
        $bad = self::$server->request('POST', '/callback', http_build_query(['name' => 'Bia', 'phone' => 'x']), ['Origin' => self::$server->url, 'Accept' => 'application/json']);
        self::assertSame([422, $refusal], [$bad['status'], Data::str(Json::map($bad['body']), 'mensagem')]);
        self::assertSame(200, self::$server->post('/callback', ['name' => 'Bia', 'phone' => '+55 11 90000-0000'])['status']);
        self::assertGreaterThan(0, $s->get(Db::class)->int("SELECT COUNT(*) FROM `ap_x_callback__requests` WHERE name = 'Bia'"));
        $s->ok('plugin_deactivate', ['plugin' => 'callback']);
    }
}
