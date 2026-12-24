<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Version;
use AgentPress\Mail\Mailer;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Users\Users;

/** Registra como terminou uma atualização e conta ao proprietário o que ele precisa saber. */
final readonly class Report
{
    public function __construct(private Settings $settings, private AuditLog $audit, private Mailer $mailer, private Users $users, private Config $config, private Translator $t)
    {
    }

    /** @param list<string> $applied migrações aplicadas */
    public function done(string $from, array $applied, bool $automatic): void
    {
        $this->settings->setInternal('update_last', ['ok' => true, 'version' => Version::CURRENT, 'from' => $from, 'at' => Clock::sql()]);
        $this->audit->write(Actor::system(), 'system.updated', 'ok', ['from' => $from, 'to' => Version::CURRENT, 'migrations' => $applied, 'automatic' => $automatic]);
        if ($automatic) {
            // Quem pediu a atualização já acompanha. Quem não pediu precisa saber que o site mudou.
            $this->mail('mail.updated', ['version' => Version::CURRENT, 'from' => $from]);
        }
    }

    /** @param bool $ran a versão nova chegou a entrar no ar e saiu por defeito */
    public function failed(string $version, ToolError|string $why, bool $ran): void
    {
        $last = Data::toMap($this->settings->internal('update_last'));
        $code = $why instanceof ToolError ? 'tool.' . $why->error : '';
        $text = $why instanceof ToolError ? $this->t->t($code, $why->params, $this->users->owner()?->locale) : $why;
        $this->settings->setInternal('update_last', ['ok' => false, 'version' => $version, 'why' => $text, 'ran' => $ran, 'at' => Clock::sql()]);
        $this->audit->write(Actor::system(), 'system.update_failed', 'error', ['version' => $version, 'why' => $why instanceof ToolError ? $why->error : $why]);
        if (Data::str($last, 'version') === $version && !Data::bool($last, 'ok', true) && Data::str($last, 'why') === $text) {
            // A tentativa automática de todo dia não repete o mesmo e-mail.
            return;
        }
        $this->mail($ran ? 'mail.update_returned' : 'mail.update_failed', ['version' => $version, 'current' => Version::CURRENT, 'why' => $text]);
    }

    public function securityWaiting(string $version): void
    {
        if ($this->settings->internal('update_warned') === $version) {
            return;
        }
        $this->settings->setInternal('update_warned', $version);
        $this->mail('mail.security_waiting', ['version' => $version]);
    }

    /** @param array<string, string|int> $params */
    private function mail(string $key, array $params): void
    {
        $owner = $this->users->owner();
        if ($owner !== null) {
            $this->mailer->notify($owner->email, $key, $params, $owner->locale, $this->config->url() . '/painel/sistema');
        }
    }
}
