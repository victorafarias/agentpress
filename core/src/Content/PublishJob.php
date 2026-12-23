<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Audit\AuditLog;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Mail\Mailer;
use AgentPress\Mcp\ToolError;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Support\Data;
use AgentPress\Users\Users;

/** Publica no horário marcado. Em conflito, não publica e avisa o responsável. */
final readonly class PublishJob implements JobHandler
{
    public function __construct(private Changesets $changesets, private AuditLog $audit, private Mailer $mailer, private Users $users, private Config $config, private Translator $t)
    {
    }

    public static function type(): string
    {
        return 'changeset.publish';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        try {
            $c = $this->changesets->find(Data::str($payload, 'changeset'));
        } catch (ToolError) {
            return ['skipped' => 'changeset_not_found'];
        }
        // Reagendado, cancelado ou já publicado: esta tarefa não vale mais.
        if ($c->status !== 'open' || $c->publishAt !== Data::str($payload, 'at')) {
            return ['skipped' => $c->status];
        }
        try {
            $this->changesets->publish($c, $c->actor());
            $this->audit->write($c->actor(), 'changeset.published_on_schedule', 'ok', [], 'changeset', $c->publicId, $c->id);

            return ['published' => $c->publicId];
        } catch (ToolError $e) {
            $this->changesets->unschedule($c);
            $this->audit->write($c->actor(), 'changeset.published_on_schedule', 'error', ['error' => $e->error], 'changeset', $c->publicId, $c->id);
            $owner = $this->users->owner();
            if ($owner !== null) {
                $this->mailer->notify($owner->email, 'mail.schedule_failed', ['title' => $c->title, 'cause' => $this->t->t('tool.' . $e->error, $e->params, $owner->locale)], $owner->locale, $this->config->url() . '/painel/historico/' . $c->publicId);
            }

            return ['error' => $e->error, 'details' => $e->details];
        }
    }
}
