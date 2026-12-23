<?php

declare(strict_types=1);

namespace AgentPress\Mail;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Monta e envia e-mails. Tudo passa pela fila, exceto o teste de entrega. */
final readonly class Mailer
{
    public function __construct(private Settings $settings, private Config $config, private Queue $queue, private Translator $t)
    {
    }

    /**
     * Põe na fila um aviso com texto traduzido.
     *
     * @param array<string, string|int> $params
     */
    public function notify(string $to, string $key, array $params = [], ?string $locale = null, ?string $link = null, ?string $replyTo = null): string
    {
        $locale ??= $this->settings->str('site.locale');
        $params += ['site' => $this->settings->str('site.name')];

        return $this->queue->push(SendMail::type(), [
            'to' => $to,
            'subject' => $this->t->t($key . '.subject', $params, $locale),
            'body' => $this->t->t($key . '.body', $params, $locale),
            'link' => $link,
            'link_label' => $link === null ? null : $this->t->t($key . '.link', $params, $locale),
            'reply_to' => $replyTo,
        ], null, 5);
    }

    /** @throws \Symfony\Component\Mailer\Exception\TransportExceptionInterface */
    public function send(string $to, string $subject, string $body, ?string $link = null, ?string $linkLabel = null, ?string $replyTo = null): void
    {
        $html = '';
        foreach (preg_split('/\n{2,}/', trim($body)) ?: [] as $p) {
            $html .= '<p style="margin:0 0 16px">' . nl2br(htmlspecialchars($p, ENT_QUOTES)) . '</p>';
        }
        $text = $body;
        if ($link !== null && $link !== '') {
            $l = htmlspecialchars($link, ENT_QUOTES);
            $html .= '<p style="margin:0 0 16px"><a href="' . $l . '" style="display:inline-block;background:#2447c5;color:#fff;padding:11px 18px;border-radius:6px;text-decoration:none;font-weight:600">'
                . htmlspecialchars($linkLabel ?? $link, ENT_QUOTES) . '</a></p><p style="margin:0;color:#47605a;font-size:13px;word-break:break-all">' . $l . '</p>';
            $text .= "\n\n" . ($linkLabel ?? '') . "\n" . $link;
        }
        $mail = (new Email())
            ->from(new Address($this->fromAddress(), $this->settings->str('mail.from_name') !== '' ? $this->settings->str('mail.from_name') : $this->settings->str('site.name')))
            ->to($to)
            ->subject(str_replace(["\r", "\n"], ' ', $subject))
            ->text($text)
            ->html('<div style="font:16px/1.55 system-ui,sans-serif;color:#12312b;max-width:560px;margin:0 auto;padding:24px">' . $html . '</div>');
        if ($replyTo !== null && $replyTo !== '') {
            $mail->replyTo($replyTo);
        }
        (new SymfonyMailer($this->transport()))->send($mail);
    }

    public function fromAddress(): string
    {
        $a = $this->settings->str('mail.from_address');

        return $a !== '' ? $a : 'nao-responda@' . (preg_replace('/^www\./', '', $this->config->host()) ?? 'localhost');
    }

    private function transport(): TransportInterface
    {
        if ($this->settings->str('mail.transport') === 'smtp') {
            $port = $this->settings->int('mail.smtp_port');
            $smtp = new EsmtpTransport($this->settings->str('mail.smtp_host'), $port, $port === 465);
            $stream = $smtp->getStream();
            if ($stream instanceof \Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream) {
                $stream->setTimeout(15);
            }
            if ($this->settings->str('mail.smtp_user') !== '') {
                $smtp->setUsername($this->settings->str('mail.smtp_user'));
                $smtp->setPassword($this->settings->str('mail.smtp_password'));
            }

            return $smtp;
        }

        return new HostingTransport();
    }
}
