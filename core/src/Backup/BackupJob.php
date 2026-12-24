<?php

declare(strict_types=1);

namespace AgentPress\Backup;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Retry;
use AgentPress\Support\Data;

final readonly class BackupJob implements JobHandler
{
    public function __construct(private Backups $backups, private AuditLog $audit)
    {
    }

    public static function type(): string
    {
        return 'system.backup';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $id = Data::str($payload, 'id');
        $b = $this->backups->build($id, Data::str($payload, 'kind'), true, self::seconds(), $job->progress(...));
        if ($b === null) {
            throw new Retry(1, 'A cópia continua em seguida.');
        }
        $this->audit->write(Actor::system(), 'system.backup_created', 'ok', ['backup' => $id, 'bytes' => $b['size'], 'files' => $b['files'], 'rows' => $b['rows']]);

        return ['backup_id' => $id, 'bytes' => $b['size'], 'files' => $b['files'], 'rows' => $b['rows']];
    }

    /** No agendador há tempo de sobra; em uma visita, o servidor corta processos longos. */
    public static function seconds(): float
    {
        return PHP_SAPI === 'cli' ? 150.0 : 12.0;
    }
}
