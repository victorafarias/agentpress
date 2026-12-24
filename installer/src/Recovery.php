<?php

declare(strict_types=1);

namespace AgentPress\Installer;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Backup\Backups;
use AgentPress\Backup\Restore;
use AgentPress\Backup\RestoreError;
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
use AgentPress\System\DailyJob;
use AgentPress\Update\Upgrade;

/** Coloca neste servidor um site que veio de uma cópia de segurança. Usado pelo instalador e pelos testes. */
final readonly class Recovery
{
    public function __construct(private Paths $paths)
    {
    }

    /**
     * Cópias que a pessoa enviou pelo gerenciador de arquivos.
     *
     * @return array<string, array{file: string, name: string, size: int, public: bool, info: array{version: string, name: string, url: string, created_at: string, media: bool, key: string}|null, error: RestoreError|null}> por identificador
     */
    public function found(): array
    {
        $out = [];
        foreach ([dirname($this->paths->public), $this->paths->data, $this->paths->data . '/storage/copias', $this->paths->public] as $dir) {
            foreach (glob($dir . '/*.tar') ?: [] as $f) {
                $error = null;
                try {
                    $info = (new Restore($this->paths, $f))->info();
                } catch (RestoreError $error) {
                    if ($error->why === 'not_a_backup') {
                        // Outro .tar qualquer da conta de hospedagem.
                        continue;
                    }
                    $info = null;
                }
                $out[substr(hash('sha256', $f), 0, 16)] = ['file' => $f, 'name' => basename($dir) . '/' . basename($f), 'size' => (int) filesize($f), 'public' => $dir === $this->paths->public, 'info' => $info, 'error' => $error];
            }
        }

        return $out;
    }

    /**
     * Avança a restauração. Devolve de 0 a 100.
     *
     * @param array<string, mixed> $values conteúdo de config.php, já com a chave da cópia
     */
    public function step(string $file, #[\SensitiveParameter] array $values, float $seconds): int
    {
        Setup::folders($this->paths->data);

        return (new Restore($this->paths, $file))->step(new Config($values), $seconds);
    }

    /**
     * O site volta com a chave antiga, que abre os segredos dele, e com o endereço e o banco novos.
     *
     * @param array<string, mixed> $db
     * @param array{key: string} $info
     *
     * @return array<string, mixed>
     */
    public static function config(string $url, array $db, #[\SensitiveParameter] string $password, array $info): array
    {
        return ['chave' => $info['key']] + Setup::config($url, $db, $password);
    }

    /**
     * Com tudo no lugar: atualiza a estrutura, se a cópia é de uma versão anterior, e registra a mudança.
     *
     * @param array<string, mixed> $values
     * @param array{version: string, name: string, url: string, created_at: string, media: bool, key: string} $info
     * @param array<string, mixed> $probe
     */
    public function finish(string $file, #[\SensitiveParameter] array $values, array $info, array $probe): void
    {
        $config = new Config($values);
        (new Migrator(new Db($config), $this->paths->root . '/core/migrations'))->run();
        $c = ContainerFactory::get($this->paths, $config);
        $settings = Kernel::service($c, Settings::class);
        $settings->setInternal('probe', $probe);
        $settings->setInternal('cron_last', '');
        Kernel::service($c, Queue::class)->pushOnce(DailyJob::type(), Clock::now()->modify('tomorrow 03:10')->format('Y-m-d H:i:s'));
        Kernel::service($c, AuditLog::class)->write(Actor::system(), 'system.restored', 'ok', ['from' => $info['url'], 'to' => $config->url(), 'backup_version' => $info['version'], 'version' => Version::CURRENT, 'made_at' => $info['created_at']]);
        // O arquivo tem a chave do site: sai de onde a pessoa o deixou, que pode ser uma pasta pública.
        Kernel::service($c, Backups::class)->adopt($file, $info);
        (new Restore($this->paths, $file))->clean();
        Upgrade::mark($this->paths);
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array{version: string, name: string, url: string, created_at: string, media: bool, key: string}
     */
    public static function info(array $s): array
    {
        return ['version' => Data::str($s, 'version'), 'name' => Data::str($s, 'name'), 'url' => Data::str($s, 'url'), 'created_at' => Data::str($s, 'created_at'), 'media' => Data::bool($s, 'media', true), 'key' => Data::str($s, 'key')];
    }
}
