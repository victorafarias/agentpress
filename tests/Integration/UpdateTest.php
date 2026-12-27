<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Database\Migrator;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\ToolError;
use AgentPress\Net\SafeHttp;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Update\Channel;
use AgentPress\Update\Keys;
use AgentPress\Update\Report;
use AgentPress\Update\Swap;
use AgentPress\Update\Upgrade;
use PHPUnit\Framework\Attributes\Depends;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Assinatura, troca de chaves e troca de pastas. A atualização inteira, com servidor web e interrupções a cada passo,
 * está em tools/pacote/atualizacao.mjs.
 */
final class UpdateTest extends IntegrationTestCase
{
    /** @var array<string, string> par de chaves de assinatura por nome, só para este teste */
    private static array $pairs = [];

    private static Paths $paths;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (['main', 'reserve', 'main2', 'reserve2', 'thief'] as $n) {
            self::$pairs[$n] = sodium_crypto_sign_keypair();
        }
        $root = dirname(self::$site->paths->public) . '/nucleo';
        mkdir($root . '/core', 0o777, true);
        file_put_contents($root . '/core/release.json', Json::encode(['keys' => ['serial' => 0, 'main' => self::pub('main'), 'reserve' => self::pub('reserve')]]));
        self::$paths = new Paths($root, self::$site->paths->public, self::$site->paths->data);
        self::$site->get(Settings::class)->set('system.update_url', '');
    }

    private static function pub(string $name): string
    {
        return base64_encode(sodium_crypto_sign_publickey(self::pair($name)));
    }

    /** @return non-empty-string */
    private static function pair(string $name): string
    {
        $p = self::$pairs[$name];
        assert($p !== '');

        return $p;
    }

    /**
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    private static function sign(array $content, string $by, string $use = Keys::RELEASE): array
    {
        $text = Json::encode($content);

        return ['format' => 1, 'content' => base64_encode($text), 'key' => self::pub($by), 'signature' => base64_encode(sodium_crypto_sign_detached($use . $text, sodium_crypto_sign_secretkey(self::pair($by))))];
    }

    /** @return array<string, mixed> */
    private static function change(int $serial, string $main, string $reserve, string $by): array
    {
        return self::sign(['serial' => $serial, 'main' => self::pub($main), 'reserve' => self::pub($reserve), 'reason' => 'teste'], $by, Keys::CHANGE);
    }

    private static function keys(): Keys
    {
        self::$site->get(Settings::class)->forget();

        return new Keys(self::$paths, self::$site->get(Settings::class));
    }

    private static function channel(): Channel
    {
        return new Channel(self::$paths, self::$site->get(Settings::class), self::keys(), self::$site->get(SafeHttp::class));
    }

    /**
     * Publica uma versão pela pasta local, sem internet.
     *
     * @param array<string, mixed> $extra
     * @param list<array<string, mixed>> $changes
     */
    private static function publish(string $zip, string $by = 'main', array $extra = [], array $changes = []): void
    {
        $dir = self::channel()->folder();
        file_put_contents($dir . '/agentpress-9.0.0.zip', $zip);
        file_put_contents($dir . '/' . Channel::FILE, Json::encode(self::sign($extra + [
            'version' => '9.0.0', 'url' => 'https://versoes.example/9.zip', 'sha256' => hash('sha256', $zip), 'size' => strlen($zip), 'published_at' => '2026-12-24T00:00:00Z',
            'secure_since' => '8.9.9', 'min_php' => '8.3.0', 'plugin_api' => '1.0', 'notes' => ['pt-BR' => 'Correção', 'en' => 'Fix'],
        ], $by) + ['key_changes' => $changes]));
    }

    private static function refused(string $code, \Closure $do): void
    {
        try {
            $do();
        } catch (ToolError $e) {
            self::assertSame($code, $e->error);

            return;
        }
        self::fail('Aceitou o que devia recusar com ' . $code);
    }

    public function testOnlyWhatTheMainKeySignedIsAccepted(): void
    {
        $zip = random_bytes(5000);
        $to = self::$site->paths->storage('atualizacao') . '/pacote.zip';
        self::publish($zip);
        $r = self::channel()->newer();
        self::assertNotNull($r);
        self::assertSame('9.0.0', $r->version);
        self::assertTrue($r->security);
        self::channel()->fetch($r, $to);
        self::assertSame($zip, file_get_contents($to));

        self::publish($zip, 'main', ['secure_since' => Version::CURRENT]);
        self::assertFalse(self::channel()->newer()?->security, 'esta versão já não tem a falha');
        self::publish($zip);

        // Um byte diferente no pacote, do mesmo tamanho.
        $bad = substr_replace($zip, chr(ord($zip[2500]) ^ 1), 2500, 1);
        file_put_contents(self::channel()->folder() . '/agentpress-9.0.0.zip', $bad);
        self::refused('update_bad_package', static fn () => self::channel()->fetch($r, $to));
        self::assertFileDoesNotExist($to);

        // Conteúdo mudado depois da assinatura, outra chave, a reserva, e a assinatura de outro uso.
        $f = self::channel()->folder() . '/' . Channel::FILE;
        $signed = Json::map((string) file_get_contents($f));
        $inside = Json::map(base64_decode(Data::str($signed, 'content'), true));
        file_put_contents($f, Json::encode(['content' => base64_encode(Json::encode(['sha256' => hash('sha256', $bad)] + $inside))] + $signed));
        self::refused('update_bad_signature', static fn () => self::channel()->newer());
        foreach (['thief', 'reserve'] as $by) {
            self::publish($zip, $by);
            self::refused('update_bad_signature', static fn () => self::channel()->newer());
        }
        file_put_contents($f, Json::encode(self::sign($inside, 'main', Keys::CHANGE)));
        self::refused('update_bad_signature', static fn () => self::channel()->newer());
        foreach (['../../x', '9.0.0/../x', '9.0', ''] as $version) {
            self::publish($zip, 'main', ['version' => $version]);
            self::refused('update_bad_signature', static fn () => self::channel()->newer());
        }
        // Versão antiga, mesmo bem assinada: não volta atrás.
        self::publish($zip, 'main', ['version' => '0.0.1']);
        self::assertNull(self::channel()->newer());
        self::publish($zip, 'main', ['size' => 900_000_000]);
        $big = self::channel()->newer();
        self::assertNotNull($big);
        self::refused('update_bad_package', static fn () => self::channel()->fetch($big, $to));
    }

    #[Depends('testOnlyWhatTheMainKeySignedIsAccepted')]
    public function testTheReserveKeyReplacesTheMainOne(): void
    {
        $zip = 'pacote';
        // A principal não troca a si mesma, nem um estranho troca, nem se pula um número.
        foreach ([self::change(1, 'thief', 'thief', 'main'), self::change(1, 'thief', 'thief', 'thief'), self::change(2, 'main2', 'reserve2', 'reserve')] as $bad) {
            self::publish($zip, 'thief', [], [$bad]);
            self::refused('update_bad_signature', static fn () => self::channel()->newer());
            self::assertSame(0, self::keys()->trusted()['serial']);
        }
        // Uma versão assinada não vale como ordem de troca.
        self::publish($zip, 'thief', [], [self::sign(['serial' => 1, 'main' => self::pub('thief'), 'reserve' => self::pub('thief')], 'reserve')]);
        self::refused('update_bad_signature', static fn () => self::channel()->newer());

        // A reserva autoriza, e a versão nova vem com a chave nova no mesmo arquivo.
        $first = self::change(1, 'main2', 'reserve', 'reserve');
        self::publish($zip, 'main2', [], [$first]);
        self::assertSame('9.0.0', self::channel()->newer()?->version);
        self::assertSame(self::pub('main2'), self::keys()->trusted()['main']);

        // A chave antiga não vale mais, e a ordem antiga, repetida, não desfaz nada.
        self::publish($zip, 'main');
        self::refused('update_bad_signature', static fn () => self::channel()->newer());
        self::publish($zip, 'main', [], [$first, self::change(1, 'main', 'reserve', 'reserve')]);
        self::refused('update_bad_signature', static fn () => self::channel()->newer());

        // Um site que ficou para trás aplica as trocas em ordem, inclusive a da própria reserva.
        self::$site->get(Settings::class)->setInternal('release_keys', []);
        self::publish($zip, 'main', [], [$first, self::change(2, 'main', 'reserve2', 'reserve')]);
        self::assertSame('9.0.0', self::channel()->newer()?->version);
        self::assertSame(['serial' => 2, 'main' => self::pub('main'), 'reserve' => self::pub('reserve2')], self::keys()->trusted());

        // Uma versão instalada depois traz chaves mais novas no pacote: valem as dela.
        file_put_contents(self::$paths->root . '/core/release.json', Json::encode(['keys' => ['serial' => 3, 'main' => self::pub('main2'), 'reserve' => self::pub('reserve2')]]));
        self::assertSame(self::pub('main2'), self::keys()->trusted()['main']);
    }

    public function testSwappingFoldersAlwaysLeavesOneThatWorks(): void
    {
        $p = dirname(self::$site->paths->public) . '/troca';
        $make = static function () use ($p): void {
            foreach (['agentpress' => 'velha', 'agentpress-nova' => 'nova'] as $d => $text) {
                @mkdir("$p/$d/core/src", 0o777, true);
                file_put_contents("$p/$d/core/boot.php", $text);
            }
        };
        $live = static fn (): string => (string) @file_get_contents("$p/agentpress/core/boot.php");
        $note = ['version' => '2', 'report' => "$p/resultado.json", 'stamp' => "$p/versao.txt"];

        $make();
        Swap::forward($p, $note);
        self::assertSame('nova', $live());
        self::assertSame('velha', file_get_contents("$p/agentpress-anterior/core/boot.php"));
        self::assertSame(0, Swap::trial($p)['failures'] ?? null);
        file_put_contents("$p/versao.txt", '2');
        Swap::back($p, 'não abriu');
        self::assertSame('velha', $live());
        self::assertNull(Swap::trial($p));
        self::assertFileDoesNotExist("$p/agentpress/em-prova.json");
        self::assertFileDoesNotExist("$p/versao.txt");
        self::assertSame('não abriu', Json::map((string) file_get_contents("$p/resultado.json"))['why'] ?? null);
        // Repetido, não faz nada: a versão boa não sai do lugar.
        Swap::back($p, 'de novo');
        self::assertSame('velha', $live());

        // Aceita: a anterior fica guardada, mas ninguém mais volta para ela.
        $make();
        Swap::forward($p, $note);
        Swap::accept($p);
        Swap::back($p, 'tarde demais');
        self::assertSame('nova', $live());

        // Caiu entre as duas renomeações: volta ao nome certo e não conta como falha.
        unlink("$p/resultado.json");
        $make();
        file_put_contents("$p/agentpress/em-prova.json", Json::encode($note + ['since' => time() - 60]));
        Swap::remove("$p/agentpress-anterior");
        rename("$p/agentpress", "$p/agentpress-anterior");
        Swap::back($p, Swap::INTERRUPTED);
        self::assertSame('velha', $live());
        self::assertFileDoesNotExist("$p/resultado.json");
        self::assertDirectoryExists("$p/agentpress-nova");

        // Só apaga as pastas que ela mesma cria.
        Swap::remove("$p/agentpress");
        self::assertSame('velha', $live());
    }

    public function testManyVisitsFailingTogetherReturnOnlyOnce(): void
    {
        $p = dirname(self::$site->paths->public) . '/juntos';
        for ($round = 0; $round < 6; ++$round) {
            foreach (['agentpress' => 'velha', 'agentpress-nova' => 'nova'] as $d => $text) {
                @mkdir("$p/$d/core/src", 0o777, true);
                file_put_contents("$p/$d/core/boot.php", $text);
            }
            Swap::forward($p, ['version' => '2']);
            self::parallel(8, static function () use ($p): bool {
                Swap::back($p, 'x');

                return true;
            });
            self::assertSame('velha', file_get_contents("$p/agentpress/core/boot.php"), "rodada $round");
        }
    }

    public function testMigrationInterruptedAnywhereFinishesLater(): void
    {
        $dir = dirname(self::$site->paths->public) . '/migracoes';
        mkdir($dir);
        $sql = ['CREATE TABLE ap_passo (id INT NOT NULL PRIMARY KEY)', 'ALTER TABLE ap_passo ADD COLUMN a INT NULL', 'ALTER TABLE ap_passo ADD COLUMN b INT NULL', 'ALTER TABLE ap_passo ADD INDEX i_a (a)'];
        file_put_contents($dir . '/9001_passos.sql', implode(";\n", $sql) . ";\n");
        $db = self::db();
        $steps = static fn (): int => $db->int("SELECT COUNT(*) FROM {migrations} WHERE scope = 'core:parcial'");
        for ($stop = 0; $stop < count($sql); ++$stop) {
            // Caiu logo depois de executar o comando $stop e antes de anotar.
            $db->conn()->executeStatement('DROP TABLE IF EXISTS ap_passo');
            $db->exec("DELETE FROM {migrations} WHERE scope = 'core:parcial' OR name = '9001_passos'");
            for ($i = 0; $i <= $stop; ++$i) {
                $db->conn()->executeStatement($sql[$i]);
                if ($i < $stop) {
                    $db->insert('migrations', ['scope' => 'core:parcial', 'name' => '9001_passos:' . $i . ':' . substr(md5($sql[$i]), 0, 8), 'applied_at' => '2026-01-01 00:00:00']);
                }
            }
            $db->insert('migrations', ['scope' => 'core:parcial', 'name' => '9001_passos:inicio', 'applied_at' => '2026-01-01 00:00:00']);
            self::assertSame(['9001_passos'], (new Migrator($db, $dir))->run(), "parada $stop");
            self::assertSame(0, $steps());
            self::assertCount(3, $db->rows('SHOW COLUMNS FROM ap_passo'));
        }
        self::assertSame([], (new Migrator($db, $dir))->run());

        // Sem interrupção, uma tabela que já existe é um erro de verdade, e não uma retomada.
        file_put_contents($dir . '/9002_repetida.sql', "CREATE TABLE ap_passo (id INT NOT NULL PRIMARY KEY);\n");
        for ($i = 0; $i < 2; ++$i) {
            try {
                (new Migrator($db, $dir))->run();
                self::fail('Escondeu um erro de verdade.');
            } catch (\Doctrine\DBAL\Exception\TableExistsException) {
            }
        }
    }

    /** Dois pacotes da integração contínua têm o mesmo número. O resumo do conteúdo diz que são outros. */
    public function testAnotherPackageWithTheSameNumberAlsoUpdatesTheDatabase(): void
    {
        $s = self::$site;
        $db = $s->get(Db::class);
        $mails = $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send'");
        $old = $s->paths->storage('cache/' . Version::CURRENT . '+pacote-antigo/twig');
        file_put_contents($old . '/x.php', '<?php');
        $db->conn()->executeStatement('ALTER TABLE ap_redirects DROP COLUMN rules, DROP COLUMN preserve_query, DROP COLUMN param_map');
        $db->exec("DELETE FROM {migrations} WHERE name IN ('0010_redirecionamentos', '0012_parametros_mapeados')");
        file_put_contents($s->paths->storage() . '/versao.txt', Version::CURRENT . '+pacote-antigo');
        self::assertTrue(Upgrade::needed($s->paths));
        self::assertLessThan(500, (new Browser($s))->get('/endereco-que-nao-existe')->status());
        self::assertFalse(Upgrade::needed($s->paths));
        self::assertCount(3, $db->rows("SHOW COLUMNS FROM ap_redirects WHERE Field IN ('rules', 'preserve_query', 'param_map')"));
        self::assertDirectoryDoesNotExist($old);
        self::assertSame($mails, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send'"), 'o número não mudou: não há versão nova para contar');
    }

    public function testReturningTellsTheOwnerOnce(): void
    {
        $s = self::$site;
        $mails = static fn (): int => $s->get(Db::class)->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send'");
        $before = $mails();
        file_put_contents($s->paths->storage('atualizacao') . '/resultado.json', Json::encode(['version' => '9.0.0', 'why' => '/: HTTP 500']));
        unlink($s->paths->storage() . '/versao.txt');
        self::assertTrue(Upgrade::needed($s->paths));
        // Várias visitas chegam juntas à versão que acabou de voltar.
        self::parallel(6, static fn (int $i, Site $x): bool => true);
        self::assertFalse(Upgrade::needed($s->paths));
        self::assertSame($before + 1, $mails());
        $s->get(Settings::class)->forget();
        $b = (new Browser($s))->login();
        self::assertStringContainsString('A versão 9.0.0 falhou e a anterior voltou sozinha', $b->get('/painel/sistema')->text());
        // A tentativa de todo dia, com o mesmo problema, não enche a caixa de entrada.
        $s->get(Report::class)->failed('9.0.0', new ToolError('update_bad_package'), false);
        $s->get(Report::class)->failed('9.0.0', new ToolError('update_bad_package'), false);
        self::assertSame($before + 2, $mails());
        self::assertStringContainsString('O pacote baixado não é o que foi assinado', $b->get('/painel/sistema')->text());
    }

    public function testFromSourceNothingIsInstalled(): void
    {
        $r = self::$site->ok('system_update');
        self::assertSame(Version::CURRENT, $r['current']);
        self::assertContains('not_a_package', Data::list($r, 'blocked_by'));
        $o = self::$site->call('system_update', ['version' => '9.0.0']);
        self::assertTrue($o->error);
        $o = self::$site->call('system_update', [], self::$site->agent('Leitor', ['content:read']));
        self::assertTrue($o->error);
        self::assertSame('system:manage', $o->missingScope);
        self::assertSame('ok', array_column(Data::maps(self::$site->ok('site_diagnose'), 'system'), 'status', 'check')['Versão'] ?? null);
    }

    public function testNoOtherTaskStartsAfterTheSwap(): void
    {
        $handler = new class implements JobHandler {
            public int $ran = 0;

            public static function type(): string
            {
                return 'teste.ultima';
            }

            public function transactional(): bool
            {
                return false;
            }

            public function handle(array $payload, JobContext $job): array
            {
                ++$this->ran;
                $job->last();

                return [];
            }
        };
        $c = new class($handler) implements ContainerInterface {
            public function __construct(private readonly object $h)
            {
            }

            public function get(string $id): object
            {
                return $this->h;
            }

            public function has(string $id): bool
            {
                return true;
            }
        };
        self::db()->exec("UPDATE {jobs} SET status = 'cancelled' WHERE status = 'queued'");
        $q = new Queue(self::db(), self::$site->paths, new NullLogger(), $c, ['teste.ultima' => $handler::class]);
        $q->push('teste.ultima');
        $q->push('teste.ultima');
        self::assertSame(1, $q->work(10));
        self::assertSame(1, $handler->ran);
    }
}
