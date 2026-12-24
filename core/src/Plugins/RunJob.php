<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Retry;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/** Uma tarefa ou um evento de plugin. Se o plugin estiver fora do ar, espera por ele até dois dias. */
final readonly class RunJob implements JobHandler
{
    public function __construct(private Host $host, private Catalog $catalog)
    {
    }

    public static function type(): string
    {
        return 'plugin.run';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $slug = Data::str($payload, 'plugin');
        if (!isset($this->host->live()[$slug])) {
            $this->catalog->forget();
            if (Data::str($payload, 'since') < Clock::sql('-2 days')) {
                return ['skipped' => 'plugin off'];
            }
            // Desligado por defeito, o plugin pode voltar corrigido: o pedido do visitante não se perde.
            throw new Retry(1800, 'O plugin ' . $slug . ' está fora do ar.');
        }
        $event = Data::str($payload, 'event');
        $data = Data::map($payload, 'data');

        return $event !== '' ? ['handlers' => $this->host->deliver($slug, $event, $data, $job->lastAttempt)] : ['found' => $this->host->job($slug, Data::str($payload, 'job'), $data, $job->lastAttempt)];
    }
}
