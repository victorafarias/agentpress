<?php

declare(strict_types=1);

namespace AgentPress\Mail;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

/** Envio da hospedagem pela função mail(), que quase todo plano compartilhado oferece. */
final class HostingTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        if (!function_exists('mail')) {
            throw new TransportException('A hospedagem desativou a função mail(). Configure um servidor SMTP.');
        }
        $original = $message->getOriginalMessage();
        if (!$original instanceof \Symfony\Component\Mime\Message) {
            throw new TransportException('Mensagem em formato inesperado.');
        }
        $email = MessageConverter::toEmail($original);
        $to = implode(', ', array_map(static fn (\Symfony\Component\Mime\Address $a): string => $a->getAddress(), $email->getTo()));
        [$head, $body] = explode("\r\n\r\n", $message->toString(), 2) + ['', ''];
        // mail() escreve To e Subject por conta própria.
        $head = (string) preg_replace('/^(To|Subject|Bcc):.*?\r\n(?![ \t])/ims', '', $head . "\r\n");
        $subject = mb_encode_mimeheader((string) $email->getSubject(), 'UTF-8', 'Q');
        error_clear_last();
        if (!@mail($to, $subject, $body, rtrim($head), '-f' . $message->getEnvelope()->getSender()->getAddress())) {
            throw new TransportException('A hospedagem recusou o envio pela função mail(). ' . (error_get_last()['message'] ?? ''));
        }
    }

    public function __toString(): string
    {
        return 'hospedagem';
    }
}
