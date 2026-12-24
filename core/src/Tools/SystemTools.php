<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Backup\Backups;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Support\Data;
use AgentPress\Update\Updates;

/** Cópia de segurança e atualização do sistema. */
final readonly class SystemTools implements ToolProvider
{
    public function __construct(private Backups $backups, private Updates $updates)
    {
    }

    public function tools(): array
    {
        return [
            new Tool(
                'backup_create',
                'system:manage',
                'Make a full backup of the site: database, images and plugins. Runs in the background: follow it with job_get. The file has the site keys inside, so only the owner downloads it, in the panel. The last 3 made by agents are kept.',
                S::obj([]),
                function (array $a, ToolContext $x): array {
                    $x->target('backup', null);

                    return $this->backups->request('agent', $x->actor()) + ['next' => 'job_get with this job_id until status is done. The owner finds the file in the panel, under Sistema/System.'];
                },
                write: true,
                output: S::obj(['job_id' => S::str(), 'backup_id' => S::str()], ['job_id', 'backup_id'], '', true),
            ),
            new Tool(
                'system_update',
                'system:manage',
                'Without version: check for a newer release and say what is new and what blocks it. With version: install that release. The system downloads it, checks the signature, copies the database, swaps the code and tests the site; if the new version fails, the previous one returns by itself. Tell the owner before installing.',
                S::obj(['version' => S::str('The version shown in "available", for example 1.0.1.', 40)]),
                function (array $a, ToolContext $x): array {
                    $version = Data::str($a, 'version');
                    $x->target('system', null);
                    if ($version !== '') {
                        return $this->updates->start($version, $x->actor()) + ['next' => 'job_get with this job_id until status is done. Then read result.updated. The site may answer slowly for a few seconds.'];
                    }
                    $s = $this->updates->status();
                    if ($s['configured']) {
                        $this->updates->check();
                        $s = $this->updates->status();
                    }

                    return ['current' => $s['current'], 'available' => $s['available'] ?? 'none: this is the newest version', 'blocked_by' => $s['blocked_by'], 'running_job' => $s['running'], 'last_update' => $s['last']];
                },
                write: true,
                transactional: false,
                output: S::obj(['current' => S::str(), 'job_id' => S::str(), 'version' => S::str()], [], '', true),
            ),
        ];
    }
}
