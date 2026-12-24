<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Queue;
use AgentPress\Queue\Retry;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class QueueTest extends IntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::db()->exec('DELETE FROM {jobs}');
        self::db()->exec('CREATE TABLE IF NOT EXISTS efeitos (nome VARCHAR(40) NOT NULL) ENGINE=InnoDB');
    }

    public function testInterruptedJobFinishesAloneAndActsOnce(): void
    {
        $q = self::queue(self::$site);
        $id = $q->push('efeito', ['nome' => 'um', 'morrer' => true]);
        // O processo grava o efeito e morre antes de concluir.
        $pid = pcntl_fork();
        if ($pid === 0) {
            self::queue(self::$site->again())->work(5);
            posix_kill(posix_getpid(), SIGKILL);
        }
        pcntl_waitpid($pid, $status);
        $db = self::db();
        self::assertSame(0, $db->int("SELECT COUNT(*) FROM efeitos WHERE nome = 'um'"), 'a transação interrompida não pode deixar efeito');
        self::assertSame('running', $q->get($id)['status'] ?? null);
        self::assertSame(0, $q->work(5), 'ainda reservada: ninguém pega antes do prazo');

        $db->exec('UPDATE {jobs} SET reserved_until = ? WHERE public_id = ?', [Clock::sql('-1 second'), $id]);
        self::assertSame(1, $q->work(5));
        self::assertSame('done', $q->get($id)['status'] ?? null);
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM efeitos WHERE nome = 'um'"));
        self::assertSame(0, $q->work(5));
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM efeitos WHERE nome = 'um'"));
    }

    public function testManyWorkersNeverRunTheSameJobTwice(): void
    {
        $q = self::queue(self::$site);
        for ($i = 0; $i < 30; ++$i) {
            $q->push('efeito', ['nome' => 'lote' . $i]);
        }
        $done = self::parallel(5, static fn (int $i, Site $s): int => self::queue($s)->work(10, 100));
        self::assertSame(30, array_sum(array_map(Data::toInt(...), $done)));
        self::assertSame(30, self::db()->int("SELECT COUNT(*) FROM efeitos WHERE nome LIKE 'lote%'"));
        self::assertSame(30, self::db()->int("SELECT COUNT(DISTINCT nome) FROM efeitos WHERE nome LIKE 'lote%'"));
    }

    public function testFailureIsRetriedThenReported(): void
    {
        $q = self::queue(self::$site);
        $id = $q->push('efeito', ['nome' => 'x', 'erro' => 'servidor recusou'], null, 2);
        $q->work(5);
        self::assertSame('queued', $q->get($id)['status'] ?? null);
        Clock::freeze(Clock::sql('+2 minutes'));
        $q->work(5);
        $job = $q->get($id) ?? [];
        self::assertSame('failed', $job['status']);
        self::assertStringContainsString('servidor recusou', Data::str($job, 'error'));
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM efeitos WHERE nome = 'x'"));
    }

    public function testRepeatingTheSameProgressIsNotALostJob(): void
    {
        $q = self::queue(self::$site);
        Clock::freeze('2026-12-24 10:00:00');
        $id = $q->push('efeito', ['nome' => 'z', 'andamento' => 40], null, 1);
        $q->work(5);
        self::assertSame('done', $q->get($id)['status'] ?? null, Data::str($q->get($id) ?? [], 'error'));
    }

    public function testWaitingDoesNotCountAsAnAttempt(): void
    {
        $q = self::queue(self::$site);
        $id = $q->push('efeito', ['nome' => 'y', 'esperar' => 30], null, 1);
        $q->work(5);
        $job = $q->get($id) ?? [];
        self::assertSame('queued', $job['status']);
        self::assertSame(0, Data::int($job, 'attempts'));
    }

    private static function queue(Site $s): Queue
    {
        $db = $s->get(Db::class);
        $handler = new EffectJob($db);
        $c = new class($handler) implements ContainerInterface {
            public function __construct(private readonly EffectJob $h)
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

        return new Queue($db, $s->paths, new NullLogger(), $c, ['efeito' => EffectJob::class]);
    }
}

/** Grava uma linha e, se pedido, falha ou mata o próprio processo antes de terminar. */
final readonly class EffectJob implements JobHandler
{
    public function __construct(private Db $db)
    {
    }

    public static function type(): string
    {
        return 'efeito';
    }

    public function transactional(): bool
    {
        return true;
    }

    public function handle(array $payload, JobContext $job): array
    {
        if (isset($payload['esperar'])) {
            throw new Retry(Data::int($payload, 'esperar'), 'limite');
        }
        for ($i = 0; $i < 3 && isset($payload['andamento']); ++$i) {
            $job->progress(Data::int($payload, 'andamento'));
        }
        $this->db->exec('INSERT INTO efeitos (nome) VALUES (?)', [Data::str($payload, 'nome')]);
        if (isset($payload['erro'])) {
            throw new \RuntimeException(Data::str($payload, 'erro'));
        }
        if (isset($payload['morrer']) && $job->attempt === 1) {
            posix_kill(posix_getpid(), SIGKILL);
        }

        return ['ok' => true];
    }
}
