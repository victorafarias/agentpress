<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Plugins\Checker;
use AgentPress\Support\Data;
use AgentPress\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Cada problema conhecido aponta arquivo, linha e correção. */
final class PluginCheckTest extends IntegrationTestCase
{
    private const MANIFEST = "{\n  \"name\": \"Teste\",\n  \"version\": \"1.0.0\",\n  \"api\": \"1.0\"\n}";
    private const MAIN = "<?php\nnamespace Plugin\\MeuTeste;\nuse AgentPress\\Plugin\\{Plugin, Registry, Site};\nreturn new class implements Plugin {\n    public function register(Registry \$r): void\n    {\n        CODIGO\n    }\n};\n";

    /**
     * @param array<string, string> $files
     *
     * @return array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>}
     */
    private static function check(array $files): array
    {
        return self::$site->get(Checker::class)->check('meu-teste', $files + ['plugin.json' => self::MANIFEST, 'plugin.php' => str_replace('CODIGO', '', self::MAIN)]);
    }

    public function testCleanPluginHasNothingToReport(): void
    {
        self::assertSame(['errors' => [], 'warnings' => []], self::check([]));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function calls(): iterable
    {
        $bad = [
            'eval' => ['eval("1;");', 'call_eval'], 'exec' => ['exec("ls");', 'call_shell'], 'crase' => ['$x = `ls`;', 'call_shell'], 'função com barra' => ['\\shell_exec("ls");', 'call_shell'], 'exit' => ['exit;', 'call_end'], 'die' => ['die("x");', 'call_end'],
            'header' => ['header("X: 1");', 'call_output'], 'cookie' => ['setcookie("a", "b");', 'call_output'], 'sessão' => ['session_start();', 'call_output'], 'PDO' => ['new \\PDO("mysql:");', 'call_database'], 'curl' => ['curl_init("https://a.example");', 'call_network'],
            'url aberta como arquivo' => ['file_get_contents("https://a.example/x");', 'call_network'], 'mail' => ['mail("a", "b", "c");', 'call_mail'], 'escrita' => ['file_put_contents("/tmp/x", "y");', 'call_files'], 'fopen para escrever' => ['fopen("/tmp/x", "w");', 'call_files'],
            'ini_set' => ['ini_set("memory_limit", "-1");', 'call_state'], 'limite de tempo' => ['set_time_limit(0);', 'call_state'], 'superglobal' => ['$x = $_POST["a"] ?? "";', 'superglobal'], 'GLOBALS' => ['$x = $GLOBALS["a"] ?? "";', 'superglobal'],
            'inclui de fora' => ['require "/etc/passwd";', 'include'], 'inclui subindo pastas' => ['require __DIR__ . "/../../outro/plugin.php";', 'include'], 'núcleo' => ['new \\AgentPress\\Database\\Db();', 'foreign_class'], 'biblioteca do núcleo' => ['\\Symfony\\Component\\Mailer\\Mailer::class;', 'foreign_class'],
            'nome escondido' => ['("ex" . "ec")("ls");', 'call_hidden'], 'nome passado como texto' => ['array_map("\\\\Exec", ["ls"]);', 'call_shell'],
            'laço' => ['while (true) { $x = 1; }', 'endless_loop'], 'laço com break de dentro' => ['for (;;) { foreach ([1] as $y) { break; } }', 'endless_loop'],
        ];
        foreach ($bad as $k => [$code, $expected]) {
            yield $k => [$code, $expected, true];
        }
        $warn = ['sleep' => ['sleep(1);', 'call_sleep'], 'echo' => ['echo "x";', 'call_echo'], 'unserialize' => ['unserialize("x");', 'call_unserialize'], 'SQL montado' => ['static fn (Site $site, string $n) => $site->db->rows("SELECT * FROM {t} WHERE n = \'$n\'");', 'sql_concat']];
        foreach ($warn as $k => [$code, $expected]) {
            yield $k => [$code, $expected, false];
        }
    }

    #[DataProvider('calls')]
    public function testDangerousCallsPointToTheLineAndTheFix(string $code, string $expected, bool $error): void
    {
        $r = self::check(['plugin.php' => str_replace('CODIGO', $code, self::MAIN)]);
        $list = $error ? $r['errors'] : $r['warnings'];
        self::assertSame([$expected], array_column($list, 'code'), json_encode($r, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame('plugin.php', $list[0]['file']);
        self::assertSame(7, $list[0]['line']);
        self::assertNotSame('', $list[0]['message']);
        self::assertNotSame('', $list[0]['fix']);
        self::assertDoesNotMatchRegularExpression('/\{\w+\}|check\./', $list[0]['message'] . $list[0]['fix'], 'texto completo, sem marcador sobrando');
    }

    public function testLoopsWithAWayOutAreFine(): void
    {
        foreach (['while (true) { if (rand(0, 1)) { break; } }', 'for (;;) { return; }', 'while (true) { foreach ([1] as $x) { break 2; } }', 'while (true) { throw new \\RuntimeException("x"); }'] as $code) {
            self::assertSame([], self::check(['plugin.php' => str_replace('CODIGO', $code, self::MAIN)])['errors'], $code);
        }
    }

    public function testSyntaxNamesAndPlaces(): void
    {
        $r = self::check(['plugin.php' => str_replace('CODIGO', '$x = ;', self::MAIN)]);
        self::assertSame(['php_syntax', 7], [$r['errors'][0]['code'], $r['errors'][0]['line']]);

        $r = self::check(['src/Um.php' => "<?php\nnamespace Plugin\\MeuTeste;\nfinal class Dois\n{\n}\n", 'src/Tres.php' => "<?php\nnamespace Plugin\\Outro;\nfinal class Tres\n{\n}\nfunction solta()\n{\n}\n", 'src/Quatro.php' => "<?php\nnamespace Plugin\\MeuTeste;\nfinal class Quatro\n{\n}\nfinal class dois\n{\n}\n"]);
        $codes = array_map(static fn (array $e): string => Data::str($e, 'file') . ':' . Data::int($e, 'line') . ' ' . Data::str($e, 'code'), $r['errors']);
        foreach (['src/Um.php:0 class_place', 'src/Tres.php:2 namespace', 'src/Tres.php:6 loose_function', 'src/Tres.php:0 class_place', 'src/Quatro.php:6 duplicate_class'] as $x) {
            self::assertContains($x, $codes);
        }
        self::assertSame(['no_return'], array_column(self::check(['plugin.php' => "<?php\nnamespace Plugin\\MeuTeste;\n\$x = 1;\n"])['errors'], 'code'));
    }

    public function testManifestProblemsNameTheField(): void
    {
        $m = static fn (string $extra): array => self::check(['plugin.json' => "{\n  \"name\": \"Teste\",\n  \"version\": \"1.0.0\",\n  \"api\": \"1.0\",\n  $extra\n}"])['errors'];
        foreach ([
            '"cor": "azul"' => 'cor', '"tables": ["Notas"]' => 'tables', '"external_hosts": ["https://a.example"]' => 'external_hosts', '"settings": [{"name": "k", "label": "K", "type": "secret", "default": "x"}]' => 'secret',
            '"settings": [{"name": "k", "label": "K", "type": "choice"}]' => 'options', '"scripts": [{"category": "marketing"}]' => 'scripts', '"scripts": [{"file": "assets/nao.js", "category": "necessary"}]' => 'assets/nao.js',
            '"rehearse": [{"data": {}}]' => 'rehearse', '"rehearse": [{"route": "POST /_ap/formulario/contato"}]' => 'belongs to the system',
        ] as $extra => $word) {
            $e = $m($extra);
            self::assertNotSame([], $e, $extra);
            self::assertStringContainsString($word, json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', $extra);
            self::assertSame(5, $e[0]['line'] ?? 5, $extra);
        }
        self::assertSame(['manifest_missing'], array_column(self::check(['plugin.json' => '{"name": '])['errors'], 'code'));
        foreach (['1.9', '2.0', '0.9'] as $api) {
            self::assertSame(['api_version'], array_column(self::check(['plugin.json' => str_replace('"api": "1.0"', '"api": "' . $api . '"', self::MANIFEST)])['errors'], 'code'), $api);
        }
    }

    public function testMigrationsOnlyTouchTheirOwnTables(): void
    {
        $sql = static fn (string $s, string $tables = '["notas"]'): array => self::check(['plugin.json' => str_replace('"api": "1.0"', '"api": "1.0",' . "\n" . '"tables": ' . $tables, self::MANIFEST), 'migrations/001_a.sql' => $s]);
        $ok = "-- Começo; com ponto e vírgula\nCREATE TABLE {notas} (\n  id INT PRIMARY KEY,\n  texto VARCHAR(80) DEFAULT 'a from b',\n  dono INT,\n  INDEX (dono),\n  FOREIGN KEY (dono) REFERENCES {notas} (id) ON DELETE CASCADE ON UPDATE CASCADE\n);\nINSERT INTO {notas} (id, texto) VALUES (1, 'x') ON DUPLICATE KEY UPDATE texto = 'y';\n";
        self::assertSame(['errors' => [], 'warnings' => []], $sql($ok));
        foreach ([
            "{$ok}UPDATE ap_users SET role = 'owner';" => ['sql_table', 10], "{$ok}DELETE FROM `ap_members`;" => ['sql_table', 10], "{$ok}INSERT INTO {notas} (id) SELECT id FROM ap_users;" => ['sql_table', 10], "{$ok}UPDATE {notas} JOIN mysql.user u SET texto = 'x';" => ['sql_table', 10],
            "{$ok}UPDATE {notas}, ap_users SET texto = 'x';" => ['sql_table', 10], "{$ok}CREATE TABLE {notas} LIKE ap_users;" => ['sql_table', 10], "{$ok}ALTER TABLE {notas} RENAME TO ap_users;" => ['sql_table', 10],
            "{$ok}INSERT INTO {notas} (id) SELECT a.id FROM {notas} a, ap_users b;" => ['sql_table', 10],
            "{$ok}ALTER TABLE {outra} ADD x INT;" => ['table_undeclared', 10], "{$ok}GRANT ALL ON *.* TO x;" => ['sql_statement', 10], "{$ok}CREATE TRIGGER t BEFORE INSERT ON {notas} FOR EACH ROW SET NEW.id = 1;" => ['sql_statement', 10],
            "{$ok}ALTER TABLE {notas} ADD CONSTRAINT fk FOREIGN KEY (dono) REFERENCES {notas} (id);" => ['sql_constraint', 10],
        ] as $s => [$code, $line]) {
            $e = $sql($s)['errors'];
            self::assertSame([[$code, $line, 'migrations/001_a.sql']], array_map(static fn (array $x): array => [$x['code'], $x['line'], $x['file']], $e), $s);
        }
        self::assertSame(['sql_destructive'], array_column($sql($ok . 'ALTER TABLE {notas} DROP COLUMN texto;')['warnings'], 'code'));
        self::assertSame(['table_never_created'], array_column($sql($ok, '["notas", "falta"]')['errors'], 'code'));
    }

    public function testComponentsAndScriptsFollowTheRulesOfTheSite(): void
    {
        $c = ['components/caixa/component.json' => '{"label": "Caixa", "schema": {"type": "object", "properties": {"t": {"type": "string", "title": "Texto"}}}, "example": {"t": "x"}}', 'components/caixa/template.twig' => '<p>{{ props.t }} {{ data.x }}</p>'];
        self::assertSame(['errors' => [], 'warnings' => []], self::check($c));
        $r = self::check(['components/caixa/component.json' => '{"label": "Caixa", "schema": {"type": "object", "properties": {"t": {"type": "string"}, "h": {"type": "string", "kind": "html"}, "l": {"type": "array", "title": "Lista", "items": {"type": "object", "properties": {"a": {"type": "string"}}}}}}, "example": {"t": "x"}}', 'components/caixa/template.twig' => '{{ props.t }}{{ rich(props.h) }}{% for i in props.l %}{{ i.a }}{% endfor %}'] + $c);
        self::assertSame([[], ['component_titles']], [$r['errors'], array_column($r['warnings'], 'code')], 'avisa, e não recusa');
        self::assertStringContainsString('código: t, l.a.', Data::str($r, 'warnings.0.message'));
        $r = self::check(['components/caixa/template.twig' => "<p>a</p>\n<script>alert(1)</script>"] + $c);
        self::assertSame(['components/caixa/template.twig', 2], [$r['errors'][0]['file'], $r['errors'][0]['line']]);
        self::assertSame(['file_missing'], array_column(self::check(['components/caixa/component.json' => $c['components/caixa/component.json']])['errors'], 'code'));
        self::assertNotSame([], self::check(['components/caixa/component.json' => '{"label": "Caixa", "schema": {"type": "object", "properties": {"t": {"type": "string"}}}, "example": {"t": 5}}'] + $c)['errors']);
        $r = self::check(['assets/a.js' => "const x = 1;\neval('x');\nlocalStorage.setItem('a', 1);\nnavigator.serviceWorker.register('/x.js');\nsetTimeout('x()', 1);\n"]);
        self::assertSame([[2, 'js_eval'], [4, 'js_worker'], [5, 'js_eval']], array_map(static fn (array $e): array => [$e['line'], $e['code']], $r['errors']));
        self::assertSame(['js_storage'], array_column($r['warnings'], 'code'));
    }

    public function testOnlyAComponentThatAsksCanStayFixedOnTheScreen(): void
    {
        $check = static fn (string $css, string $more = ''): array => array_column(self::check(['components/bolha/component.json' => '{"label": "Bolha"' . $more . '}', 'components/bolha/template.twig' => '<p class="b">a</p>', 'components/bolha/style.css' => $css])['errors'], 'message');
        $asks = ', "capabilities": ["fixed-overlay"]';
        self::assertStringContainsString('fixed-overlay', implode($check('.b { position: fixed }')), 'o erro diz como pedir');
        foreach (['.b { position: fixed; z-index: 40; right: 0; bottom: 0 }', '.b { position: fixed }', '.b { position: fixed; z-index: auto } @media (max-width: 40rem) { :scope { position: fixed; z-index: -1 } }'] as $css) {
            self::assertSame([], $check($css, $asks), $css);
        }
        foreach (['.b { position: fixed; z-index: 41 }', '.b { position: fixed; z-index: var(--z) }', '.b { position: fixed; z-index: calc(40 + 20) }', 'html { position: fixed }', 'body { overflow: hidden }', '.b { --p: fixed; position: var(--p) }'] as $css) {
            self::assertCount(1, $check($css, $asks), $css);
        }
        self::assertCount(1, $check('.b { --p: fixed; position: var(--p) }'), 'nem por outro caminho');
        self::assertCount(1, $check('.b { color: red }', ', "capabilities": ["tudo"]'));
        self::assertCount(1, $check('.b { color: red }', ', "capabilities": "fixed-overlay"'));
        // Um componente que o agente escreve direto no site não tem como pedir.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Bolha']), 'changeset_id');
        self::assertSame('invalid_component', Data::str(self::$site->call('component_save', ['changeset_id' => $cs, 'handle' => 'site/bolha', 'template' => '<p class="b">a</p>', 'css' => '.b { position: fixed }', 'example' => []])->data, 'error.code'));
    }

    public function testTheSizeLimitCountsWhatWasWritten(): void
    {
        $with = static fn (int $bytes): string => str_pad(str_repeat('<b>a</b>', 450), $bytes, ' ');
        $check = static fn (string $twig): array => self::check(['components/grande/component.json' => '{"label": "Grande"}', 'components/grande/template.twig' => $twig])['errors'];
        self::assertSame([], $check($with(39_900)), 'as marcas que o sistema põe em 450 elementos não contam');
        self::assertStringContainsString('40 KB', Data::str($check($with(40_100))[0] ?? [], 'message'));
    }

    public function testFilesOutOfPlaceAreRefused(): void
    {
        foreach (['../../../config.php', 'src/../plugin.php', 'src/minusculo.php', '.htaccess', 'assets/a.php', 'plugin.phtml', 'assets/.htaccess', '/etc/passwd', "plugin.json\n", 'components/Caixa/component.json'] as $path) {
            $o = self::$site->call('plugin_write', ['plugin' => 'meu-teste', 'files' => [['path' => $path, 'text' => 'x']]]);
            self::assertSame('plugin_bad_files', Data::str($o->data, 'error.code'), $path);
        }
        foreach (['Meu', 'a', 'core', 'site', 'a--b', 'com_traco', '-a', 'nome-comprido-demais-para-caber'] as $slug) {
            self::assertContains(Data::str(self::$site->call('plugin_write', ['plugin' => $slug, 'files' => [['path' => 'plugin.json', 'text' => '{}']]])->data, 'error.code'), ['plugin_bad_slug', 'invalid_arguments'], $slug);
        }
    }

    public function testEditsAndVersions(): void
    {
        $s = self::$site;
        $main = substr(str_replace('CODIGO', '$x = 1;', self::MAIN), 6);
        self::assertSame('1.0.0', $s->ok('plugin_write', ['plugin' => 'editado', 'files' => [['path' => 'plugin.json', 'text' => self::MANIFEST], ['path' => 'plugin.php', 'text' => str_replace('MeuTeste', 'Editado', $main)]]])['version']);
        $r = $s->ok('plugin_read', ['plugin' => 'editado', 'files' => ['plugin.php']]);
        self::assertStringNotContainsString('<?', Data::str($r, 'files.0.text'), 'a marca do PHP não sai nem entra: firewalls olham os dois lados');
        self::assertStringStartsWith('namespace', Data::str($r, 'files.0.text'));
        self::assertSame('1.0.0+2', $s->ok('plugin_write', ['plugin' => 'editado', 'edits' => [['path' => 'plugin.php', 'find' => '$x = 1;', 'replace' => '$x = 2;']]])['version']);
        self::assertStringContainsString('$x = 2;', Data::str($s->ok('plugin_read', ['plugin' => 'editado', 'files' => ['plugin.php']]), 'files.0.text'));
        self::assertStringContainsString('$x = 1;', Data::str($s->ok('plugin_read', ['plugin' => 'editado', 'version' => '1.0.0', 'files' => ['plugin.php']]), 'files.0.text'), 'a versão antiga não muda');
        $o = $s->call('plugin_write', ['plugin' => 'editado', 'edits' => [['path' => 'plugin.php', 'find' => 'não está lá', 'replace' => 'x'], ['path' => 'plugin.php', 'find' => 'public', 'replace' => 'x'], ['path' => 'src/Nada.php', 'find' => 'a', 'replace' => 'b']]]);
        self::assertCount(2, Data::maps($o->data, 'error.details.problems'));
        self::assertSame('1.0.0+3', $s->ok('plugin_write', ['plugin' => 'editado', 'base' => '1.0.0', 'files' => [['path' => 'README.md', 'text' => 'Nota']]])['version']);
        self::assertSame('plugin_version_not_found', Data::str($s->call('plugin_write', ['plugin' => 'editado', 'base' => '9.9.9', 'files' => [['path' => 'README.md', 'text' => 'Nota']]])->data, 'error.code'));
        self::assertSame(['plugin_check_failed', 'plugin_check_failed'], [
            Data::str((function () use ($s): \AgentPress\Mcp\Outcome {
                $s->ok('plugin_write', ['plugin' => 'editado', 'edits' => [['path' => 'plugin.php', 'find' => '$x = 1;', 'replace' => 'exit;']]]);

                return $s->call('plugin_activate', ['plugin' => 'editado']);
            })()->data, 'error.code'),
            Data::str($s->call('plugin_activate', ['plugin' => 'editado'])->data, 'error.code'),
        ]);
        // O código fica na versão, não na auditoria.
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE detail LIKE '%namespace Plugin%'"));
    }

    public function testWithoutSelfCallTheAgentIsToldAndProbationIsStricter(): void
    {
        // casa.example não existe: é o mesmo que uma hospedagem que não deixa o servidor chamar a si mesmo.
        self::$site->ok('plugin_write', ['plugin' => 'sem-ensaio', 'files' => [['path' => 'plugin.json', 'text' => self::MANIFEST], ['path' => 'plugin.php', 'text' => str_replace(['MeuTeste', 'CODIGO'], ['SemEnsaio', ''], self::MAIN)]]]);
        $c = self::$site->ok('plugin_check', ['plugin' => 'sem-ensaio']);
        self::assertSame([true, false], [$c['ok'], $c['rehearsed']]);
        self::assertArrayHasKey('why_not_rehearsed', $c);
        $a = self::$site->ok('plugin_activate', ['plugin' => 'sem-ensaio']);
        self::assertSame([false, true], [Data::bool($a, 'rehearsal.ran'), $a['strict']]);
        self::assertStringContainsString('72 hours', Data::str($a, 'warning'));
        self::assertGreaterThan(gmdate('Y-m-d\TH:i:s', time() + 71 * 3600), Data::str($a, 'probation_until'));
        self::assertFalse(self::$site->ok('plugin_list')['site_can_call_itself']);
    }

    public function testOnlyWhoWritesCodeSeesPlugins(): void
    {
        $editor = self::$site->agent('Editor', ['content:read', 'content:write', 'content:publish']);
        foreach (['plugin_list' => [], 'plugin_read' => ['plugin' => 'editado'], 'plugin_activate' => ['plugin' => 'editado'], 'plugin_write' => ['plugin' => 'x1', 'files' => []]] as $tool => $args) {
            self::assertSame('missing_scope', Data::str(self::$site->call($tool, $args, $editor)->data, 'error.code'), $tool);
        }
        // Um pacote com plugin também não: publicar conteúdo não pode ser a porta dos fundos do código.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Com plugin']), 'changeset_id');
        self::$site->ok('plugin_write', ['plugin' => 'limpo', 'changeset_id' => $cs, 'files' => [['path' => 'plugin.json', 'text' => self::MANIFEST], ['path' => 'plugin.php', 'text' => str_replace(['MeuTeste', 'CODIGO'], ['Limpo', ''], self::MAIN)]]]);
        foreach (['changeset_publish', 'changeset_revert'] as $tool) {
            self::assertSame('missing_scope', Data::str(self::$site->call($tool, ['changeset_id' => $cs], $editor)->data, 'error.code'), $tool);
        }
        self::assertSame('missing_scope', Data::str(self::$site->call('changeset_publish', ['changeset_id' => $cs, 'publish_at' => '2030-01-01T10:00'], $editor)->data, 'error.code'));
    }
}
