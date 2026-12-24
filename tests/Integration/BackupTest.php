<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Agents\Agents;
use AgentPress\Audit\AuditLog;
use AgentPress\Backup\Backups;
use AgentPress\Backup\Restore;
use AgentPress\Backup\RestoreError;
use AgentPress\Backup\Tar;
use AgentPress\Database\Db;
use AgentPress\Installer\Recovery;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Media\MediaLibrary;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\Attributes\Depends;

/**
 * Uma cópia restaurada em outro servidor é o mesmo site. Com AP_TEST_DB_2, o destino é outro banco:
 * a cópia feita no MySQL precisa servir no MariaDB, e o contrário.
 */
final class BackupTest extends IntegrationTestCase
{
    private const PAGES = ['/', '/quartos', '/eventos', '/contato', '/sitemap.xml', '/nao-existe'];

    /** @var list<array{\PDO, string, string}> bancos e pastas a apagar */
    private static array $extra = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $s = self::$site;
        $photos = [];
        foreach (['serra' => [1500, 900], 'vale' => [900, 700], 'jardim' => [700, 700]] as $name => [$w, $h]) {
            $im = imagecreatetruecolor($w, $h);
            imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), $h, $h, (int) imagecolorallocate($im, 90, 140, 60));
            ob_start();
            imagejpeg($im);
            $photos[$name] = $s->get(MediaLibrary::class)->add((string) ob_get_clean(), $name . '.jpg', 'Foto ' . $name, '', null, $s->actor())->publicId;
        }
        (new CasaAroeira(static fn (string $tool, array $args): array => $s->ok($tool, $args)))->create($photos);
        // O que só membros veem fica em outra pasta, fora da pública.
        file_put_contents($s->paths->storage('media-restrita') . '/contrato.jpg', 'imagem restrita');
        file_put_contents($s->paths->storage('plugins/arquivos/recados') . '/nota.txt', 'guardado por um plugin');
        $s->get(Queue::class)->work(60);
        self::$site->get(Settings::class)->set('mail.smtp_password', 'segredo-do-smtp');
        self::$site->get(Users::class)->create('vera@example.com', 'Vera', Site::PASSWORD, 'admin', 'pt-BR');
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$extra as [$pdo, $name, $dir]) {
            $pdo->exec("DROP DATABASE IF EXISTS `$name`");
            Site::remove($dir);
        }
        parent::tearDownAfterClass();
    }

    public function testAgentMakesABackupButOnlyTheOwnerTakesIt(): string
    {
        $s = self::$site;
        $r = $s->ok('backup_create');
        $s->get(Queue::class)->work(60);
        $job = $s->ok('job_get', ['job_id' => $r['job_id']]);
        self::assertSame('done', $job['status'], $s->log());
        self::assertSame($r['backup_id'], Data::str($job, 'result.backup_id'));
        $id = Data::str($r, 'backup_id');

        $b = (new Browser($s))->login('vera@example.com');
        self::assertStringContainsString('Pedida por um agente', $b->get('/painel/sistema')->text());
        self::assertStringNotContainsString('/baixar', $b->body());
        self::assertSame(403, $b->get('/painel/sistema/copias/' . $id . '/baixar')->status());

        // Entrar vale como confirmação por 10 minutos; depois disso a senha é pedida de novo.
        $b = (new Browser($s))->login();
        self::assertSame(200, $b->get('/painel/sistema/copias/' . $id . '/baixar')->status());
        self::assertSame('application/x-tar', $b->header('Content-Type'));
        self::assertStringContainsString('no-store', $b->header('Cache-Control'));
        self::db()->exec('UPDATE {sessions} SET reauth_at = NULL');
        self::assertStringContainsString('Confirme que é você', $b->get('/painel/sistema/copias/' . $id . '/baixar')->text());
        self::assertSame(404, (new Browser($s))->login()->get('/painel/sistema/copias/20200101-000000-aaaaaaaaaaaa/baixar')->status());

        $file = (string) $s->get(Backups::class)->file($id);
        self::assertSame(0o600, fileperms($file) & 0o777);
        // Um .tar comum: qualquer programa abre.
        exec('tar -tf ' . escapeshellarg($file), $list, $code);
        self::assertSame(0, $code);
        self::assertContains('site.json', $list);
        self::assertContains('banco.jsonl.gz', $list);
        self::assertNotEmpty(preg_grep('#^media/.+\.(webp|jpg|avif)$#', $list) ?: []);

        return $file;
    }

    #[Depends('testAgentMakesABackupButOnlyTheOwnerTakesIt')]
    public function testRestoredElsewhereItIsTheSameSite(string $file): void
    {
        $from = self::$site;
        // Interrompida a cada passo, no menor pedaço possível, e retomada como em outra requisição.
        [$to, $steps] = $this->restore($file, 'novo_', 'https://nova.example/loja', 0.0);
        self::assertGreaterThan(10, $steps);

        $a = new Browser($from);
        $b = new Browser($to);
        $b->base = 'https://nova.example/loja';
        foreach (self::PAGES as $p) {
            $old = $a->get($p);
            $new = $b->get($p);
            self::assertSame($old->status(), $new->status(), $p);
            [$x, $y] = [self::plain($old->body(), 'https://casa.example', ''), self::plain($new->body(), 'https://nova.example/loja', '/loja')];
            $at = strspn($x ^ $y, "\0");
            self::assertTrue($x === $y, $p . ': …' . substr($x, max(0, $at - 80), 200) . "\n≠ …" . substr($y, max(0, $at - 80), 200));
        }
        // Todas as imagens, byte a byte.
        self::assertGreaterThan(3, count(self::tree($from->paths->media())));
        foreach (Backups::roots($from->paths) as $name => $dir) {
            self::assertSame(self::tree($dir), self::tree(Backups::roots($to->paths)[$name]), $name);
        }
        // Todas as linhas que importam.
        foreach (['entries', 'revisions', 'media', 'objects', 'users', 'agents', 'access_tokens', 'audit_log', 'settings'] as $t) {
            $n = $from->get(Db::class)->int("SELECT COUNT(*) FROM {{$t}}");
            self::assertGreaterThanOrEqual($t === 'audit_log' ? 1 : $n - 6, $to->get(Db::class)->int("SELECT COUNT(*) FROM {{$t}}"), $t);
        }
        self::assertSame(0, $to->get(Db::class)->int('SELECT COUNT(*) FROM {sessions}'));
        // A chave veio junto, então os segredos abrem; a corrente da auditoria continua inteira.
        self::assertSame('segredo-do-smtp', $to->get(Settings::class)->str('mail.smtp_password'));
        self::assertTrue($to->get(AuditLog::class)->verify()['ok']);
        // Quem entrava continua entrando, e o agente segue editando.
        self::assertStringContainsString('Sistema', $b->login('vera@example.com')->get('/painel/sistema')->text());
        $to->ok('settings_update', ['settings' => ['site.name' => 'Casa Aroeira de volta']]);
        self::assertStringContainsString('Casa Aroeira de volta', $b->get('/')->body());
        // Restaurado, o arquivo entra na lista de cópias do site novo.
        self::assertCount(1, $to->get(Backups::class)->all());
        self::assertDirectoryDoesNotExist($to->paths->data . '/storage/restauracao');
    }

    /** O mesmo token funciona depois da mudança de hospedagem, se o endereço é o mesmo. */
    #[Depends('testAgentMakesABackupButOnlyTheOwnerTakesIt')]
    public function testAgentTokenSurvivesTheMove(string $file): void
    {
        $s = self::$site;
        $agents = $s->get(Agents::class);
        $a = $agents->create('Leva e traz', $s->owner, $s->actor());
        [$token] = $agents->issue('personal', $a['id'], ['content:read'], '+1 day');
        $id = $s->get(Backups::class)->request('user', $s->actor())['backup_id'];
        $s->get(Queue::class)->work(60);
        [$to] = $this->restore((string) $s->get(Backups::class)->file($id), 'ap_', 'https://casa.example', 5.0);
        $b = new Browser($to);
        $b->json('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 't', 'version' => '1']]], ['Authorization' => 'Bearer ' . $token]);
        self::assertSame(200, $b->status());
        self::assertStringContainsString('serverInfo', $b->body());
    }

    #[Depends('testAgentMakesABackupButOnlyTheOwnerTakesIt')]
    public function testDamagedOrForgedFilesAreRefusedBeforeTouchingTheDatabase(string $file): void
    {
        $dir = sys_get_temp_dir() . '/agentpress-testes/' . self::$site->database . '_ruins';
        @mkdir($dir, 0o777, true);
        self::$extra[] = [Site::pdo(), self::$site->database . '_ruins', $dir];
        $whole = (string) file_get_contents($file);
        $cases = [
            // Um byte trocado no meio de uma imagem.
            'byte' => [substr_replace($whole, chr(ord($whole[intdiv(strlen($whole), 2)]) ^ 1), intdiv(strlen($whole), 2), 1), 'damaged'],
            // O envio parou antes do fim.
            'pedaço' => [substr($whole, 0, (int) (strlen($whole) * 0.7)), 'damaged'],
            'outro' => ['não é uma cópia', 'not_a_backup'],
            'fuga' => [self::forge(['media/../../fora.txt' => 'x']), 'damaged'],
            'php' => [self::forge(['media/2026/porta.php' => '<?php']), 'damaged'],
            'htaccess' => [self::forge(['media/.htaccess' => 'x']), 'damaged'],
            'estranho' => [self::forge(['config.php' => 'x']), 'damaged'],
            'futura' => [self::forge([], ['version' => '99.0.0']), 'newer'],
        ];
        foreach ($cases as $name => [$bytes, $why]) {
            $paths = new Paths(dirname(__DIR__, 2), "$dir/$name/public", "$dir/$name/dados");
            @mkdir($paths->public . '/media', 0o777, true);
            file_put_contents("$dir/$name/copia.tar", $bytes);
            $r = new Restore($paths, "$dir/$name/copia.tar");
            try {
                $r->info();
                for ($i = 0; $i < 50; ++$i) {
                    // O endereço do banco não existe: chegar até ele daria outro erro.
                    $r->step(new Config(['url' => 'https://x.example', 'banco' => ['servidor' => 'nao.existe.invalid', 'nome' => 'x']]), 5.0);
                }
                self::fail('Aceitou: ' . $name);
            } catch (RestoreError $e) {
                self::assertSame($why, $e->why, $name);
            }
            self::assertFileDoesNotExist("$dir/fora.txt");
            self::assertFileDoesNotExist("$dir/$name/fora.txt");
            // A lista do instalador diz o motivo de cada uma, e esconde o que é só outro .tar da conta.
            if ($why !== 'damaged') {
                self::assertSame($why === 'newer' ? ['newer'] : [], array_values(array_map(static fn (array $c): ?string => $c['error']?->why, (new Recovery($paths))->found())), $name);
            }
        }
    }

    public function testPanelMakesAndDeletesAndPeopleHaveALimit(): void
    {
        $s = self::$site;
        $b = (new Browser($s))->login();
        $before = count($s->get(Backups::class)->all());
        $b->get('/painel/sistema')->post('/painel/sistema/copias');
        self::assertStringContainsString('A cópia vai começar', $b->text());
        $s->get(Queue::class)->work(60);
        self::assertCount($before + 1, $s->get(Backups::class)->all());
        self::assertStringContainsString('Pedida no painel', $b->get('/painel/sistema')->text());
        $id = $s->get(Backups::class)->all()[0]['id'];
        $b->post('/painel/sistema/copias/' . $id . '/apagar');
        self::assertStringContainsString('Cópia apagada', $b->text());
        self::assertCount($before, $s->get(Backups::class)->all());
        // As pedidas por pessoas não somem sozinhas, então têm teto.
        for ($i = count(array_filter($s->get(Backups::class)->all(), static fn (array $x): bool => $x['kind'] === 'user')); $i < 10; ++$i) {
            $n = Backups::newId();
            file_put_contents($s->paths->storage('copias') . "/$n.tar", '');
            file_put_contents($s->paths->storage('copias') . "/$n.json", Json::encode(['kind' => 'user', 'created_at' => '2026-01-01 00:00:00']));
        }
        self::assertSame(409, $b->get('/painel/sistema')->post('/painel/sistema/copias')->status());
        self::assertStringContainsString('o máximo guardado', $b->text());
        // As dos agentes giram: ficam as 3 mais novas.
        for ($i = 0; $i < 4; ++$i) {
            $s->ok('backup_create');
            $s->get(Queue::class)->work(60);
        }
        self::assertCount(3, array_filter($s->get(Backups::class)->all(), static fn (array $x): bool => $x['kind'] === 'agent'));
    }

    /** @return array{Site, int} o site restaurado e em quantos passos */
    private function restore(string $file, string $prefix, string $url, float $seconds): array
    {
        [$host, $port] = explode(':', getenv('AP_TEST_DB_2') ?: (getenv('AP_TEST_DB') ?: 'mysql:3306')) + ['', '3306'];
        $pass = getenv('AP_TEST_DB_PASSWORD') ?: 'raiz';
        $pdo = new \PDO("mysql:host=$host;port=$port;charset=utf8mb4", 'root', $pass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $name = self::$site->database . '_r' . count(self::$extra);
        $pdo->exec("CREATE DATABASE `$name`");
        $base = sys_get_temp_dir() . '/agentpress-testes/' . $name;
        @mkdir($base . '/public/media', 0o777, true);
        self::$extra[] = [$pdo, $name, $base];
        $paths = new Paths(dirname(__DIR__, 2), $base . '/public', $base . '/dados');
        copy($file, $base . '/copia.tar');

        $recovery = new Recovery($paths);
        $found = array_values($recovery->found());
        self::assertCount(1, $found);
        $info = $found[0]['info'];
        self::assertNotNull($info);
        self::assertSame('Casa Aroeira', $info['name']);
        self::assertSame(Version::CURRENT, $info['version']);
        $values = Recovery::config($url, ['host' => $host, 'port' => (int) $port, 'name' => $name, 'user' => 'root', 'prefix' => $prefix], $pass, $info);
        $steps = 0;
        do {
            $done = $recovery->step($found[0]['file'], $values, $seconds);
            ++$steps;
        } while ($done < 100 && $steps < 5000);
        self::assertSame(100, $done, 'a restauração não andou');
        $recovery->finish($found[0]['file'], $values, $info, []);
        Config::write($paths->config(), $values);

        return [Site::open($paths, $name), $steps];
    }

    /** A página sem o que muda de propósito: endereço e pasta do site. */
    private static function plain(string $html, string $url, string $base): string
    {
        $html = str_replace([$url, str_replace('/', '\/', $url)], ['URL', 'URL'], $html);
        if ($base !== '') {
            $html = (string) preg_replace('#(["\'(,=\s])' . preg_quote($base, '#') . '(?=[/"\'])#', '$1', $html);
            $html = str_replace(['href=""', 'content=""'], ['href="/"', 'content="/"'], $html);
        }

        // O selo dos formulários vem de uma hora e de um sorteio; o nome da folha de estilo, da pasta do site.
        return (string) preg_replace(['/name="_(selo|hora|csrf)" value="[^"]*"/', '#_estilo/\w+\.css#'], '', $html);
    }

    /** @return array<string, string> */
    private static function tree(string $dir): array
    {
        $out = [];
        /** @var \SplFileInfo $f */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $n = substr($f->getPathname(), strlen($dir));
            if (!str_starts_with($n, '/_estilo/')) {
                $out[$n] = (string) md5_file($f->getPathname());
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Uma cópia montada à mão, com os itens dados.
     *
     * @param array<string, string> $files
     * @param array<string, string> $site
     */
    private static function forge(array $files, array $site = []): string
    {
        $f = tmpfile();
        self::assertIsResource($f);
        Tar::addText($f, 'site.json', Json::encode($site + ['format' => 1, 'version' => Version::CURRENT, 'name' => 'x', 'url' => 'https://x.example', 'created_at' => '2026-01-01T00:00:00Z', 'key' => base64_encode(random_bytes(32))]));
        foreach ($files as $n => $text) {
            Tar::addText($f, $n, $text);
        }
        Tar::finish($f);
        rewind($f);

        return (string) stream_get_contents($f);
    }
}
