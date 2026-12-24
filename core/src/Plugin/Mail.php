<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Mail\SendMail;
use AgentPress\Plugins\Trial;
use AgentPress\Queue\Queue;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Text;

/** E-mail pela fila do sistema. */
final readonly class Mail
{
    private const PER_HOUR = 200;

    /** @internal */
    public function __construct(private Queue $queue, private RateLimiter $limits, private string $slug, private string $owner, private ?Trial $trial)
    {
    }

    public function send(string $to, string $subject, string $text, string $replyTo = ''): bool
    {
        $to = Text::email($to);
        if ($to === null) {
            return false;
        }
        if ($this->trial?->record('mail', ['to' => $to, 'subject' => $subject, 'text' => mb_strcut($text, 0, 2000)]) === true) {
            return true;
        }
        if ($this->limits->hit('plugin-mail', $this->slug, self::PER_HOUR, 3600) > 0) {
            // Um plugin não pode gastar a cota de envio do site inteiro.
            return false;
        }
        $this->queue->push(SendMail::type(), ['to' => $to, 'subject' => mb_substr($subject, 0, 200), 'body' => $text, 'reply_to' => Text::email($replyTo)], null, 5);

        return true;
    }

    public function owner(string $subject, string $text, string $replyTo = ''): bool
    {
        return $this->send($this->owner, $subject, $text, $replyTo);
    }
}
