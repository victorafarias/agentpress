<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Kernel\Kernel;
use AgentPress\Log\FileLogger;
use AgentPress\Mail\Mailer;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

final class SettingsAndMailTest extends IntegrationTestCase
{
    private const SECRET = 'Senha-do-Smtp-9431';

    public function testSecretsAreEncryptedAndNeverShown(): void
    {
        $s = self::$site->get(Settings::class);
        $s->set('mail.smtp_password', self::SECRET);
        $raw = self::db()->row("SELECT * FROM {settings} WHERE name = 'mail.smtp_password'") ?? [];
        self::assertStringNotContainsString(self::SECRET, (string) json_encode(array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $raw)));
        self::assertSame(1, (int) $raw['is_secret']);
        self::assertSame(self::SECRET, self::$site->again()->get(Settings::class)->str('mail.smtp_password'));
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($s->visible()));

        self::$site->get(FileLogger::class)->error('falhou com ' . self::SECRET, ['exception' => new \RuntimeException('conexão ' . self::SECRET), 'password' => 'abc', 'Authorization' => 'Bearer agp_01ARZ3NDEKTSV4RRFFQ69G5FAV_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']);
        $log = implode('', array_map(static fn (string $f): string => (string) file_get_contents($f), glob(self::$site->paths->storage('logs') . '/*') ?: []));
        self::assertStringNotContainsString(self::SECRET, $log);
        self::assertStringNotContainsString('aaaaaaaaaaaaaaaa', $log);

        $b = (new Browser(self::$site))->login()->get('/painel/sistema');
        self::assertSame(200, $b->status());
        self::assertStringNotContainsString(self::SECRET, $b->body());
    }

    public function testDeliveryFailureShowsTheCauseInThePanel(): void
    {
        $s = self::$site->get(Settings::class);
        $s->set('mail.transport', 'smtp');
        $s->set('mail.smtp_host', '127.0.0.1');
        $s->set('mail.smtp_port', 9);
        self::db()->exec('DELETE FROM {jobs}');
        self::$site->get(Mailer::class)->notify('rita@example.com', 'mail.password_changed', [], 'en');
        for ($i = 0; $i < 6; ++$i) {
            self::$site->get(Queue::class)->work(5);
            Clock::freeze(Clock::sql('+12 hours'));
        }
        Clock::freeze(null);
        self::assertSame('failed', self::db()->value("SELECT status FROM {jobs} WHERE type = 'mail.send'"));
        $b = (new Browser(self::$site))->login()->get('/painel/sistema');
        self::assertStringContainsString('127.0.0.1:9', $b->text());
        self::assertStringNotContainsString(self::SECRET, $b->body());
    }

    /** Depois de acertar o servidor de e-mail, o que falhou antes não pode deixar o aviso aceso sem saída. */
    public function testFailedMailCanBeSentAgainOrDismissed(): void
    {
        $s = self::$site->get(Settings::class);
        $s->set('mail.transport', 'smtp');
        $s->set('mail.smtp_host', '127.0.0.1');
        $s->set('mail.smtp_port', 9);
        self::db()->exec('DELETE FROM {jobs}');
        $fail = static function (string ...$to): void {
            foreach ($to as $address) {
                self::$site->get(Mailer::class)->notify($address, 'mail.password_changed', [], 'en');
            }
            self::db()->exec("UPDATE {jobs} SET status = 'failed', attempts = 3, error = 'sem servidor', finished_at = ? WHERE type = 'mail.send' AND status = 'queued'", [Clock::sql()]);
        };
        $id = static fn (string $to): string => Data::toStr(self::db()->value("SELECT public_id FROM {jobs} WHERE type = 'mail.send' AND payload LIKE ?", ['%' . $to . '%']));
        $fail('rita@example.com', 'davi@example.com', 'lia@example.com');

        $b = (new Browser(self::$site))->login()->get('/painel/sistema');
        self::assertStringContainsString('3 e-mails não foram enviados', $b->text());
        self::assertStringContainsString('rita@example.com', $b->text());

        $rita = $id('rita@example.com');
        $b->post('/painel/sistema/emails/' . $rita . '/reenviar');
        self::assertStringContainsString('voltou para a fila', $b->text());
        self::assertSame(['status' => 'queued', 'attempts' => 0, 'error' => null], self::db()->row('SELECT status, attempts, error FROM {jobs} WHERE public_id = ?', [$rita]));
        self::assertSame(404, $b->get('/painel/sistema')->post('/painel/sistema/emails/' . $rita . '/reenviar')->status(), 'o mesmo e-mail não entra duas vezes na fila');

        $davi = $id('davi@example.com');
        $b->get('/painel/sistema')->post('/painel/sistema/emails/' . $davi . '/dispensar');
        self::assertSame(['status' => 'cancelled', 'payload' => '{}'], self::db()->row('SELECT status, payload FROM {jobs} WHERE public_id = ?', [$davi]));
        self::assertStringContainsString('Um e-mail não foi enviado', $b->get('/painel/sistema')->text());

        $fail('ana@example.com');
        $b->get('/painel/sistema')->post('/painel/sistema/emails/dispensar');
        self::assertStringContainsString('Sem falhas recentes', $b->get('/painel/sistema')->text());
        self::assertSame(0, self::db()->int("SELECT COUNT(*) FROM {jobs} WHERE status = 'failed'"));
    }

    public function testHostingLimitHoldsMessagesWithoutFailing(): void
    {
        $s = self::$site->get(Settings::class);
        $s->set('mail.transport', 'hosting');
        $s->set('mail.per_minute', 2);
        self::db()->exec('DELETE FROM {jobs}');
        foreach ([1, 2] as $i) {
            self::db()->insert('jobs', ['public_id' => \AgentPress\Support\Ids::ulid(), 'type' => 'mail.send', 'payload' => '{}', 'status' => 'done', 'run_at' => Clock::sql(), 'created_at' => Clock::sql(), 'finished_at' => Clock::sql()]);
        }
        $id = self::$site->get(Mailer::class)->notify('rita@example.com', 'mail.password_changed');
        self::$site->get(Queue::class)->work(5);
        $job = self::$site->get(Queue::class)->get($id) ?? [];
        self::assertSame('queued', $job['status']);
        self::assertGreaterThan(Clock::sql(), $job['run_at']);
        Kernel::service(self::$site->c, Settings::class)->set('mail.per_minute', 10);
    }
}
