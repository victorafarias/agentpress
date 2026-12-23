<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Support\Clock;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;

final class AuditTest extends IntegrationTestCase
{
    public function testFiftySimultaneousWritesKeepTheChain(): void
    {
        $audit = self::$site->get(AuditLog::class);
        $before = $audit->verify()['rows'];
        self::parallel(10, static function (int $i, Site $s): bool {
            for ($n = 0; $n < 5; ++$n) {
                $s->get(AuditLog::class)->write(Actor::system(), 'teste.simultaneo', 'ok', ['processo' => $i, 'n' => $n, 'texto' => 'ação']);
            }

            return true;
        });
        $r = $audit->verify();
        self::assertTrue($r['ok'], (string) $r['problem']);
        self::assertSame($before + 50, $r['rows']);
    }

    public function testRemovingARowIsDetected(): void
    {
        $audit = self::$site->get(AuditLog::class);
        foreach (['a', 'b', 'c'] as $x) {
            $audit->write(Actor::system(), 'teste.' . $x);
        }
        self::assertTrue($audit->verify()['ok']);
        $db = self::db();
        $row = $db->row('SELECT * FROM {audit_log} ORDER BY id DESC LIMIT 1 OFFSET 1');
        self::assertNotNull($row);
        $db->exec('DELETE FROM {audit_log} WHERE id = ?', [$row['id']]);
        self::assertSame('row_removed', $audit->verify()['problem']);
        $db->insert('audit_log', $row);
        self::assertTrue($audit->verify()['ok']);

        // Apagar a última também aparece.
        $last = $db->row('SELECT * FROM {audit_log} ORDER BY id DESC LIMIT 1') ?? [];
        $db->exec('DELETE FROM {audit_log} WHERE id = ?', [$last['id']]);
        self::assertSame('tail_removed', $audit->verify()['problem']);
        $db->insert('audit_log', $last);

        $db->exec("UPDATE {audit_log} SET outcome = 'denied' WHERE id = ?", [$last['id']]);
        self::assertSame('row_changed', $audit->verify()['problem']);
        $db->exec("UPDATE {audit_log} SET outcome = 'ok' WHERE id = ?", [$last['id']]);
        self::assertTrue($audit->verify()['ok']);
    }

    public function testPruningKeepsTheChainVerifiable(): void
    {
        $audit = self::$site->get(AuditLog::class);
        Clock::freeze('2020-01-01 10:00:00');
        // Linhas antigas no meio da corrente atual seriam impossíveis na prática; aqui basta a mais antiga.
        $before = $audit->verify()['rows'];
        Clock::freeze(null);
        Clock::freeze(Clock::now()->modify('+14 months')->format('Y-m-d H:i:s'));
        $audit->write(Actor::system(), 'teste.depois');
        self::assertSame($before, $audit->prune(12));
        $r = $audit->verify();
        self::assertTrue($r['ok'], (string) $r['problem']);
        self::assertSame(1, $r['rows']);
    }
}
