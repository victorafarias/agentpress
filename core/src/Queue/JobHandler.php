<?php

declare(strict_types=1);

namespace AgentPress\Queue;

interface JobHandler
{
    /** Nome gravado em ap_jobs.type. */
    public static function type(): string;

    /**
     * Quando verdadeiro, handle() e a conclusão da tarefa entram na mesma transação:
     * se o processo cair no meio, nada fica gravado e a repetição não duplica o efeito.
     */
    public function transactional(): bool;

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed> resultado, visível em job_get
     */
    public function handle(array $payload, JobContext $job): array;
}
