<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Support\Data;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\Server;
use AgentPress\Tests\Site;
use PHPUnit\Framework\TestCase;

/** Os plugins de exemplos/plugins, escritos por agente, seguem funcionando como no dia em que foram feitos. */
final class ReferencePluginsTest extends TestCase
{
    private static Server $server;
    private static Site $site;

    public static function setUpBeforeClass(): void
    {
        self::$server = Server::start();
        self::$site = self::$server->site;
        CasaAroeira::build(self::$site);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /** @param array<string, string> $change */
    private static function install(string $slug, array $change = []): void
    {
        $base = dirname(__DIR__, 2) . '/exemplos/plugins/' . $slug;
        $files = [];
        /** @var \SplFileInfo $f */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $files[] = ['path' => substr($f->getPathname(), strlen($base) + 1), 'text' => strtr((string) file_get_contents($f->getPathname()), $change)];
        }
        $w = self::$site->ok('plugin_write', ['plugin' => $slug, 'files' => $files]);
        self::assertSame(['ok' => true], $w['check'], 'nem erro nem aviso');
        $a = self::$site->ok('plugin_activate', ['plugin' => $slug]);
        self::assertTrue(Data::bool($a, 'rehearsal.ran'));
    }

    public function testBookingCalendar(): void
    {
        $db = self::$site->get(Db::class);
        $room = Data::str(self::$site->ok('content_search', ['type' => 'quarto', 'query' => 'Ipê']), 'entries.0.entry_id');
        self::assertNotSame('', $room);
        preg_match('/"quarto": "([0-9A-Z]{26})"/', (string) file_get_contents(dirname(__DIR__, 2) . '/exemplos/plugins/reservas/plugin.json'), $m);
        self::install('reservas', [$m[1] ?? '' => $room]);
        $year = (int) date('Y') + 1;
        $ask = static fn (string $from, string $to, string $name): array => self::$server->post('/reservas-pedir', ['quarto' => $room, 'chegada' => "$year-$from", 'saida' => "$year-$to", 'pessoas' => '2', 'nome' => $name, 'email' => 'ana@example.com', 'telefone' => '+55 35 99999-0000']);
        self::assertSame(200, $ask('03-10', '03-13', 'Ana Souza')['status']);
        self::assertSame(422, $ask('03-12', '03-15', 'Bia Lima')['status'], 'datas que se cruzam');
        self::assertSame(200, $ask('03-13', '03-15', 'Caio Prado')['status'], 'chegada no dia da saída anterior');
        self::assertSame(2, $db->int('SELECT COUNT(*) FROM `ap_x_reservas__bookings`'), 'o ensaio não deixou nada');
        self::assertSame(2, $db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND (payload LIKE '%Ana Souza%' OR payload LIKE '%Caio Prado%')"));
        self::assertSame(0, $db->int('SELECT COUNT(*) FROM {plugin_incidents}'));
    }

    public function testNoticeToAnotherSystem(): void
    {
        self::install('atendimento');
        $r = self::$site->ok('plugin_read', ['plugin' => 'atendimento']);
        self::assertSame(['form.submitted'], Data::list($r, 'rehearsal.summary.events'));
        self::assertSame(['endereco' => 'url', 'chave' => 'secret'], array_column(Data::maps($r, 'settings'), 'type', 'name'));
    }
}
