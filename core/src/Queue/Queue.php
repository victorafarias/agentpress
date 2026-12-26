<?php

declare(strict_types=1);

namespace AgentPress\Queue;

use AgentPress\Database\Db;
use AgentPress\Kernel\Paths;
use AgentPress\Log\Redactor;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Fila em banco. Quem reserva a tarefa grava o número da tentativa, e só essa tentativa pode concluí-la:
 * um processo lento que perdeu a reserva não sobrescreve o resultado do que a retomou.
 */
final class Queue
{
    private const LEASE = 180;

    private bool $stop = false;

    /** @param array<string, class-string<JobHandler>> $handlers */
    public function __construct(
        private readonly Db $db,
        private readonly Paths $paths,
        private readonly LoggerInterface $log,
        private readonly ContainerInterface $container,
        private readonly array $handlers,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public function push(string $type, array $payload = [], ?string $runAt = null, int $maxAttempts = 3): string
    {
        $id = Ids::ulid();
        $at = $runAt ?? Clock::sql();
        $this->db->insert('jobs', [
            'public_id' => $id, 'type' => $type, 'payload' => Json::encode((object) $payload), 'status' => 'queued',
            'max_attempts' => $maxAttempts, 'run_at' => $at, 'created_at' => Clock::sql(),
        ]);
        $this->db->afterCommit(fn () => $this->hint(Clock::parse($at)->getTimestamp()));

        return $id;
    }

    /** Agenda só se não houver outra igual à espera. */
    public function pushOnce(string $type, string $runAt): void
    {
        if ($this->db->value("SELECT 1 FROM {jobs} WHERE type = ? AND status IN ('queued','running') LIMIT 1", [$type]) === null) {
            $this->push($type, [], $runAt);
        }
    }

    public function cancel(string $publicId): bool
    {
        return $this->db->exec("UPDATE {jobs} SET status = 'cancelled', finished_at = ? WHERE public_id = ? AND status = 'queued'", [Clock::sql(), $publicId]) === 1;
    }

    /** Põe de volta na fila uma tarefa que esgotou as tentativas, como se fosse nova. */
    public function retry(string $type, string $publicId): bool
    {
        $now = Clock::sql();
        $ok = $this->db->exec("UPDATE {jobs} SET status = 'queued', attempts = 0, progress = 0, run_at = ?, error = NULL, finished_at = NULL WHERE type = ? AND public_id = ? AND status = 'failed'", [$now, $type, $publicId]) === 1;
        if ($ok) {
            $this->db->afterCommit(fn () => $this->hint(Clock::parse($now)->getTimestamp()));
        }

        return $ok;
    }

    /** Desiste de uma tarefa que falhou, ou de todas do tipo. O conteúdo sai do banco, porque ninguém mais vai usá-lo. */
    public function dismiss(string $type, ?string $publicId = null): int
    {
        return $this->db->exec("UPDATE {jobs} SET status = 'cancelled', payload = '{}' WHERE type = ? AND status = 'failed'" . ($publicId === null ? '' : ' AND public_id = ?'), $publicId === null ? [$type] : [$type, $publicId]);
    }

    /** @return array<string, mixed>|null */
    public function get(string $publicId): ?array
    {
        return $this->db->row('SELECT * FROM {jobs} WHERE public_id = ?', [$publicId]);
    }

    /** Há algo a fazer agora? Olha só um arquivo, para não custar uma consulta em cada visita. */
    public static function due(string $storage): bool
    {
        $t = @file_get_contents($storage . '/fila.txt');

        return $t === false || (int) $t <= time();
    }

    /**
     * Executa tarefas vencidas até acabar o tempo. Devolve quantas rodaram.
     *
     * @param bool $plugins falso deixa de fora as tarefas que executam código de plugins
     */
    public function work(float $seconds, int $max = 50, bool $plugins = true): int
    {
        $end = microtime(true) + $seconds;
        $n = 0;
        while ($n < $max && !$this->stop && microtime(true) < $end) {
            $job = $this->reserve($plugins);
            if ($job === null) {
                break;
            }
            $this->run($job);
            ++$n;
        }
        $this->refreshHint();

        return $n;
    }

    /** @return array<string, mixed>|null */
    private function reserve(bool $plugins): ?array
    {
        $only = $plugins ? '' : " AND type NOT LIKE 'plugin.%'";
        for ($i = 0; $i < 5; ++$i) {
            $now = Clock::sql();
            $row = $this->db->row(
                "SELECT id FROM {jobs} WHERE status = 'queued' AND run_at <= ?$only ORDER BY run_at, id LIMIT 1",
                [$now],
            ) ?? $this->db->row("SELECT id FROM {jobs} WHERE status = 'running' AND reserved_until < ?$only ORDER BY reserved_until LIMIT 1", [$now]);
            if ($row === null) {
                return null;
            }
            $id = Data::int($row, 'id');
            $ok = $this->db->exec(
                "UPDATE {jobs} SET status = 'running', attempts = attempts + 1, reserved_until = ? WHERE id = ? AND ((status = 'queued' AND run_at <= ?) OR (status = 'running' AND reserved_until < ?))",
                [Clock::sql('+' . self::LEASE . ' seconds'), $id, $now, $now],
            );
            if ($ok === 1) {
                return $this->db->row('SELECT * FROM {jobs} WHERE id = ?', [$id]);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $job */
    private function run(array $job): void
    {
        $id = Data::int($job, 'id');
        $attempt = Data::int($job, 'attempts');
        $max = Data::int($job, 'max_attempts');
        $type = Data::str($job, 'type');
        if ($attempt > $max) {
            $this->finish($id, $attempt, 'failed', null, 'A tarefa foi interrompida em todas as tentativas.');

            return;
        }
        $class = $this->handlers[$type] ?? null;
        $handler = $class === null ? null : $this->container->get($class);
        if (!$handler instanceof JobHandler) {
            $this->finish($id, $attempt, 'failed', null, 'Tipo de tarefa desconhecido: ' . $type);

            return;
        }
        $ctx = new JobContext(Data::str($job, 'public_id'), $attempt, $attempt >= $max, function (int $p) use ($id, $attempt): void {
            $this->db->exec("UPDATE {jobs} SET progress = ?, reserved_until = ? WHERE id = ? AND attempts = ? AND status = 'running'", [$p, Clock::sql('+' . self::LEASE . ' seconds'), $id, $attempt]);
            // O número de linhas mudadas não serve: o mesmo andamento, no mesmo segundo, não muda nenhuma.
            if ($this->db->value("SELECT 1 FROM {jobs} WHERE id = ? AND attempts = ? AND status = 'running'", [$id, $attempt]) === null) {
                throw new \RuntimeException('Outro processo assumiu esta tarefa.');
            }
        }, function (): void {
            $this->stop = true;
        });
        try {
            $payload = Json::map($job['payload'] ?? null);
            if ($handler->transactional()) {
                $this->db->tx(function () use ($handler, $payload, $ctx, $id, $attempt): void {
                    $r = $handler->handle($payload, $ctx);
                    if (!$this->finish($id, $attempt, 'done', $r, null)) {
                        throw new \RuntimeException('Outro processo assumiu esta tarefa.');
                    }
                });
            } else {
                $this->finish($id, $attempt, 'done', $handler->handle($payload, $ctx), null);
            }
        } catch (Retry $e) {
            $this->db->exec("UPDATE {jobs} SET status = 'queued', attempts = attempts - 1, run_at = ?, reserved_until = NULL, error = ? WHERE id = ? AND attempts = ?", [Clock::sql('+' . max(1, $e->seconds) . ' seconds'), $e->getMessage(), $id, $attempt]);
        } catch (\Throwable $e) {
            $msg = mb_substr(Redactor::text($e->getMessage()), 0, 2000);
            $this->log->error('Tarefa falhou: ' . $type, ['exception' => $e, 'tentativa' => $attempt]);
            if ($attempt >= $max) {
                $this->finish($id, $attempt, 'failed', null, $msg);
            } else {
                $this->db->exec("UPDATE {jobs} SET status = 'queued', run_at = ?, reserved_until = NULL, error = ? WHERE id = ? AND attempts = ?", [Clock::sql('+' . (60 * 4 ** ($attempt - 1)) . ' seconds'), $msg, $id, $attempt]);
            }
        }
    }

    /** @param array<string, mixed>|null $result */
    private function finish(int $id, int $attempt, string $status, ?array $result, ?string $error): bool
    {
        return $this->db->exec(
            // Concluída, a tarefa não precisa mais do conteúdo: um aviso por e-mail leva dados de visitantes.
            'UPDATE {jobs} SET status = ?, result = ?, error = ?, progress = ?, finished_at = ?, reserved_until = NULL' . ($status === 'done' ? ", payload = '{}'" : '') . ' WHERE id = ? AND attempts = ?',
            [$status, $result === null ? null : Json::encode((object) $result), $error, $status === 'done' ? 100 : 0, Clock::sql(), $id, $attempt],
        ) === 1;
    }

    private function hint(int $at): void
    {
        $f = $this->paths->storage() . '/fila.txt';
        $now = @file_get_contents($f);
        if ($now === false || (int) $now > $at) {
            @file_put_contents($f, (string) $at, LOCK_EX);
        }
    }

    private function refreshHint(): void
    {
        $next = $this->db->value("SELECT LEAST(COALESCE((SELECT MIN(run_at) FROM {jobs} WHERE status = 'queued'), '2099-01-01 00:00:00'), COALESCE((SELECT MIN(reserved_until) FROM {jobs} WHERE status = 'running'), '2099-01-01 00:00:00'))");
        // No máximo 10 minutos à frente: se o arquivo ficar errado, a fila volta a andar sozinha.
        $at = min(time() + 600, is_string($next) ? Clock::parse($next)->getTimestamp() : time() + 600);
        @file_put_contents($this->paths->storage() . '/fila.txt', (string) $at, LOCK_EX);
    }

    public function purge(): void
    {
        $this->db->exec("DELETE FROM {jobs} WHERE status IN ('done','cancelled') AND finished_at < ?", [Clock::sql('-14 days')]);
        $this->db->exec("DELETE FROM {jobs} WHERE status = 'failed' AND finished_at < ?", [Clock::sql('-90 days')]);
    }
}
