<?php

declare(strict_types=1);

namespace AgentPress\System;

use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Queue;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Users\OneTimeTokens;
use AgentPress\Users\Sessions;
use Psr\Container\ContainerInterface;

/** Limpeza e resumos de todo dia. Cada parte é independente: a falha de uma não impede as outras. */
final readonly class DailyJob implements JobHandler
{
    /** @param list<class-string<DailyTask>> $tasks módulos com trabalho diário próprio */
    public function __construct(
        private Queue $queue,
        private RateLimiter $limits,
        private Sessions $sessions,
        private OneTimeTokens $tokens,
        private AuditLog $audit,
        private Settings $settings,
        private Health $health,
        private Db $db,
        private ContainerInterface $container,
        private array $tasks,
    ) {
    }

    public static function type(): string
    {
        return 'system.daily';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $done = [];
        $errors = [];
        foreach ($this->parts() as $name => $fn) {
            try {
                $fn();
                $done[] = $name;
            } catch (\Throwable $e) {
                $errors[$name] = $e->getMessage();
            }
            $job->progress((int) (count($done) * 90 / 10));
        }
        $this->queue->push(self::type(), [], Clock::now()->modify('tomorrow 03:10')->format('Y-m-d H:i:s'));

        return ['done' => $done, 'errors' => $errors];
    }

    /** @return array<string, \Closure(): mixed> */
    private function parts(): array
    {
        $parts = [
            'limits' => $this->limits->purge(...),
            'sessions' => $this->sessions->purge(...),
            'tokens' => $this->tokens->purge(...),
            'jobs' => $this->queue->purge(...),
            'audit_prune' => fn () => $this->audit->prune($this->settings->int('privacy.audit_months')),
            'audit_check' => $this->health->checkAudit(...),
        ];
        foreach ($this->tasks as $class) {
            $task = $this->container->get($class);
            if ($task instanceof DailyTask) {
                $parts[$class] = $task->daily(...);
            }
        }
        $parts['idempotency'] = fn () => $this->db->exec('DELETE FROM {idempotency_keys} WHERE expires_at < ?', [Clock::sql()]);

        return $parts;
    }
}
