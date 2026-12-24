<?php

declare(strict_types=1);

namespace AgentPress\Installer;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Database\Migrator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\ContainerFactory;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Queue\Queue;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\System\DailyJob;
use AgentPress\Theme\Starter;
use AgentPress\Update\Upgrade;
use AgentPress\Users\User;
use AgentPress\Users\Users;
use Psr\Container\ContainerInterface;

/** Cria pastas, banco, configurações e a conta do proprietário. Usado pelo instalador e pelos testes. */
final class Setup
{
    /**
     * @param array<string, mixed> $db host, port, name, user e prefix
     *
     * @return array<string, mixed>
     */
    public static function config(string $url, array $db, #[\SensitiveParameter] string $password): array
    {
        return [
            'url' => $url,
            'chave' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
            'cron' => Ids::secret(18),
            'banco' => [
                'servidor' => Data::str($db, 'host'), 'porta' => Data::int($db, 'port', 3306), 'nome' => Data::str($db, 'name'),
                'usuario' => Data::str($db, 'user'), 'senha' => $password, 'prefixo' => Data::str($db, 'prefix', 'ap_'),
            ],
        ];
    }

    /**
     * Pode ser repetido depois de uma falha: cada etapa aproveita o que já existe.
     *
     * @param array<string, mixed> $values conteúdo de config.php
     * @param array<string, mixed> $answers respostas da pessoa
     *
     * @return array{ContainerInterface, User}
     */
    public static function run(Paths $paths, #[\SensitiveParameter] array $values, array $answers): array
    {
        self::folders($paths->data);
        $config = new Config($values);
        (new Migrator(new Db($config), $paths->root . '/core/migrations'))->run();
        $c = ContainerFactory::get($paths, $config);
        $settings = Kernel::service($c, Settings::class);
        $db = Kernel::service($c, Db::class);
        $user = $db->tx(static function () use ($c, $settings, $answers, $db): User {
            $consent = Data::bool($answers, 'privacy.consent', true);
            foreach ([
                'site.name' => Data::str($answers, 'site.name'), 'site.locale' => Data::str($answers, 'site.locale', 'pt-BR'), 'site.timezone' => Data::str($answers, 'site.timezone', 'America/Sao_Paulo'),
                'privacy.controller' => Data::str($answers, 'privacy.controller'), 'privacy.contact' => Data::str($answers, 'privacy.contact'), 'consent.enabled' => $consent, 'analytics.enabled' => $consent,
            ] as $k => $v) {
                $settings->set($k, $v);
            }
            $settings->setInternal('probe', Data::map($answers, 'probe'));
            $users = Kernel::service($c, Users::class);
            $email = Data::str($answers, 'account.email');
            $user = $users->byEmail($email) ?? $users->create($email, Data::str($answers, 'account.name'), Ids::secret(), 'owner', Data::str($answers, 'locale', 'pt-BR'));
            $db->update('users', ['password_hash' => Data::str($answers, 'password_hash')], ['id' => $user->id]);
            Kernel::service($c, AuditLog::class)->write(Actor::user($user->id), 'system.installed', 'ok', ['version' => Version::CURRENT]);
            Kernel::service($c, Queue::class)->pushOnce(DailyJob::type(), Clock::now()->modify('tomorrow 03:10')->format('Y-m-d H:i:s'));

            return $user;
        });
        Kernel::service($c, Starter::class)->apply(Data::str($answers, 'site.starter'));
        Upgrade::mark($paths);

        return [$c, $user];
    }

    public static function folders(string $dir): void
    {
        foreach (['', '/plugins', '/storage'] as $sub) {
            if (!is_dir($dir . $sub) && !@mkdir($dir . $sub, 0o750, true)) {
                throw new \RuntimeException('Não foi possível criar a pasta ' . basename($dir) . $sub);
            }
        }
        // Segunda barreira, caso a pasta fique dentro da área pública.
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
        file_put_contents($dir . '/index.php', "<?php http_response_code(404);\n");
    }
}
