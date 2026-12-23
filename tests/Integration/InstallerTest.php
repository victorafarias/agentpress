<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\I18n\Translator;
use AgentPress\Installer\DatabaseCheck;
use AgentPress\Installer\Installer;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

final class InstallerTest extends IntegrationTestCase
{
    private const GOOD = ['php', 'extensoes', 'https', 'escrita_publica', 'escrita_fora', 'chamada_a_si', 'enderecos', 'vazamento', 'autorizacao', 'bem_conhecidos', 'texto_com_codigo', 'apos_resposta', 'limites', 'argon2id'];

    public function testEverySimulatedServerFailureShowsTheFix(): void
    {
        $explain = new \ReflectionMethod(Installer::class, 'explain');
        $installer = new Installer(self::$site->paths);
        $all = array_fill_keys(self::GOOD, ['ok' => true, 'valor' => 'x']);
        foreach (self::GOOD as $k) {
            foreach ([false, null] as $state) {
                $checks = $explain->invoke($installer, array_replace($all, [$k => ['ok' => $state, 'valor' => '1', 'faltam' => ['gd']]]));
                self::assertIsArray($checks);
                $bad = array_values(array_filter($checks, static fn (mixed $c): bool => is_array($c) && $c['kind'] !== 'ok'));
                self::assertCount(1, $bad, $k);
                self::assertIsArray($bad[0]);
                self::assertIsString($bad[0]['fix']);
                foreach (['pt-BR', 'en'] as $l) {
                    $t = new Translator(dirname(__DIR__, 2) . '/core/lang');
                    self::assertNotSame($bad[0]['fix'], $t->t($bad[0]['fix'], [], $l), 'sem texto: ' . $bad[0]['fix']);
                }
            }
        }
        // Dados dentro da pasta pública e arquivo legível pela internet: não instala.
        $checks = $explain->invoke($installer, array_replace($all, ['escrita_fora' => ['ok' => false], 'vazamento' => ['ok' => false]]));
        self::assertIsArray($checks);
        self::assertContains('falha', array_column($checks, 'kind', 'name'));
    }

    public function testEachDatabaseFailureHasItsOwnExplanation(): void
    {
        [$host, $port] = explode(':', getenv('AP_TEST_DB') ?: 'mysql:3306');
        $ok = ['host' => $host, 'port' => (int) $port, 'name' => self::$site->database, 'user' => 'root', 'prefix' => 'ap_'];
        $keys = [];
        foreach ([[['host' => 'servidor.invalido'], 'raiz'], [[], 'senha errada'], [['name' => 'nao_existe_mesmo'], 'raiz'], [['prefix' => 'com espaço'], 'raiz'], [['port' => 1], 'raiz']] as [$change, $pass]) {
            [$error] = DatabaseCheck::run($change + $ok, $pass);
            self::assertIsString($error);
            self::assertNotSame($error, (new Translator(dirname(__DIR__, 2) . '/core/lang'))->t($error));
            $keys[] = $error;
        }
        self::assertGreaterThanOrEqual(4, count(array_unique($keys)));
        self::assertNull(DatabaseCheck::run(['prefix' => 'outro_'] + $ok, 'raiz')[0]);
    }

    public function testInstallerIsGoneAfterInstalling(): void
    {
        $b = new Browser(self::$site);
        self::assertSame(404, $b->get('/instalar')->status());
        self::assertSame(404, $b->get('/instalar/conta')->status());
    }
}
