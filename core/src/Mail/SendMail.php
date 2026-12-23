<?php

declare(strict_types=1);

namespace AgentPress\Mail;

use AgentPress\Database\Db;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Retry;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/** Envia um e-mail da fila, sem passar do limite por minuto e por dia da hospedagem. */
final readonly class SendMail implements JobHandler
{
    public function __construct(private Mailer $mailer, private Settings $settings, private Db $db)
    {
    }

    public static function type(): string
    {
        return 'mail.send';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        if ($this->settings->str('mail.transport') !== 'smtp') {
            foreach ([['-1 minute', $this->settings->int('mail.per_minute'), 60], ['-1 day', $this->settings->int('mail.per_day'), 3600]] as [$since, $max, $wait]) {
                if ($this->db->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND status = 'done' AND finished_at > ?", [Clock::sql($since)]) >= $max) {
                    throw new Retry($wait, 'Limite de envio da hospedagem atingido.');
                }
            }
        }
        $this->mailer->send(Data::str($payload, 'to'), Data::str($payload, 'subject'), Data::str($payload, 'body'), Data::strOrNull($payload, 'link'), Data::strOrNull($payload, 'link_label'), Data::strOrNull($payload, 'reply_to'));
        // O endereço e o texto não precisam ficar guardados depois da entrega.
        $this->db->exec('UPDATE {jobs} SET payload = ? WHERE public_id = ?', ['{}', $job->id]);

        return ['sent' => true];
    }
}
