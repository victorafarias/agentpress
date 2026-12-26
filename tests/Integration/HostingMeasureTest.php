<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Support\Data;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;

/** A medição em hospedagem trabalha em uma instalação à parte e não deixa nada para trás no site de verdade. */
final class HostingMeasureTest extends IntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        defined('AGENTPRESS_MEDIDA') || define('AGENTPRESS_MEDIDA', true);
        require_once dirname(__DIR__, 2) . '/tools/sonda/medir.php';
        // Uma porta fechada: a página que a medição pede a si mesma não sai para a internet.
        putenv('AGENTPRESS_LOOPBACK=127.0.0.1:1');
    }

    public static function tearDownAfterClass(): void
    {
        putenv('AGENTPRESS_LOOPBACK');
        parent::tearDownAfterClass();
    }

    public function testMeasuresApartAndLeavesTheSiteAsItWas(): void
    {
        $before = $this->photo();
        $m = new \AgentPressMedida(self::$site->paths);
        self::assertSame([], $m->state());
        $m->start(1000);
        $last = -1;
        for ($n = 0; $n < 200 && ($done = $m->step(2)) < 100; ++$n) {
            self::assertGreaterThanOrEqual($last, $done, 'o andamento não volta');
            $last = $done;
        }
        $r = Data::map($m->state(), 'relatorio');
        self::assertGreaterThanOrEqual(1000, Data::int($r, 'dados.paginas_vistas_em_30_dias'));
        self::assertCount(4, Data::maps($r, 'painel.telas'));
        self::assertSame(40, Data::int($r, 'leitura_por_agente.chamadas'));
        self::assertGreaterThan(0, Data::int($r, 'memoria.pico_mb'));
        self::assertNotSame('', Data::str($r, 'banco'));
        // Este site não está em um servidor: sem a página para pedir, a medida fica em branco, e não reprovada.
        self::assertNull(Data::get($r, 'pagina_em_cache.mediana_ms'));
        self::assertNull(Data::get($r, 'pagina_em_cache.ok'));

        $text = (string) json_encode($r);
        foreach ([self::$site->database, 'casa.example', dirname(self::$site->paths->public)] as $private) {
            self::assertStringNotContainsString($private, $text, 'o relatório vai para uma página pública');
        }
        self::assertSame($before, $this->photo());
        self::assertDirectoryDoesNotExist(self::$site->paths->storage('medida') . '/site');
    }

    public function testStoppingHalfwayDeletesWhatWasCreated(): void
    {
        $before = $this->photo();
        $m = new \AgentPressMedida(self::$site->paths);
        $m->start(1000);
        $m->step(0.01);
        self::assertNotSame($before, $this->photo(), 'a instalação à parte devia existir a esta altura');
        $m->cancel();
        self::assertSame($before, $this->photo());
        self::assertSame([], $m->state());
    }

    /** A Hostinger recusa a 21ª conexão do mesmo processo com o banco. Aqui o limite é menor, para sobrar folga lá. */
    public function testFitsInAHostWithFewDatabaseConnections(): void
    {
        $user = 'ap_' . bin2hex(random_bytes(6));
        $root = Site::pdo();
        $root->exec("CREATE USER '$user'@'%' IDENTIFIED BY 'poucas' WITH MAX_USER_CONNECTIONS 3");
        $file = self::$site->paths->config();
        $original = (string) file_get_contents($file);
        try {
            $root->exec('GRANT ALL ON `' . self::$site->database . "`.* TO '$user'@'%'");
            $values = Data::toMap(require $file);
            $values['banco'] = ['usuario' => $user, 'senha' => 'poucas'] + Data::map($values, 'banco');
            Config::write($file, $values);
            self::assertSame($user, Config::load($file)?->database()['user']);
            $m = new \AgentPressMedida(self::$site->paths);
            $m->start(1000);
            for ($n = 0; $n < 200 && $m->step(2) < 100; ++$n) {
            }
            $r = Data::map($m->state(), 'relatorio');
            self::assertCount(4, Data::maps($r, 'painel.telas'));
            self::assertSame(40, Data::int($r, 'leitura_por_agente.chamadas'));
        } finally {
            file_put_contents($file, $original);
            $root->exec("DROP USER '$user'@'%'");
        }
    }

    public function testNeverDeletesTablesWithAnotherPrefix(): void
    {
        $before = $this->photo();
        file_put_contents(self::$site->paths->storage('medida') . '/estado.json', '{"prefixo":"ap_","fase":"limpar"}');
        $m = new \AgentPressMedida(self::$site->paths);
        try {
            $m->cancel();
            self::fail('apagaria as tabelas do site');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('nada foi apagado', $e->getMessage());
        } finally {
            unlink(self::$site->paths->storage('medida') . '/estado.json');
        }
        self::assertSame($before, $this->photo());
    }

    /** @return array<string, int> tabela => linhas, de todas as tabelas do banco */
    private function photo(): array
    {
        $db = self::$site->get(Db::class);
        $out = [];
        foreach ($db->column('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name') as $t) {
            $out[Data::toStr($t)] = Data::toInt($db->conn()->fetchOne('SELECT COUNT(*) FROM `' . Data::toStr($t) . '`'));
        }

        return $out;
    }
}
