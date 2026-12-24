<?php

declare(strict_types=1);

namespace AgentPress\Installer;

use AgentPress\Database\Db;
use AgentPress\Support\Data;

/** Testa a conexão e explica cada falha. Nunca altera nem apaga tabelas que já existem. */
final class DatabaseCheck
{
    /**
     * @param array<string, mixed> $f
     *
     * @return array{string|null, array<string, string>}
     */
    public static function run(array $f, #[\SensitiveParameter] string $password): array
    {
        $prefix = Data::str($f, 'prefix');
        if (preg_match('/^[a-z][a-z0-9_]{0,18}_$/D', $prefix) !== 1) {
            return ['install.db.prefix_invalid', []];
        }
        if (Data::str($f, 'name') === '' || Data::str($f, 'user') === '') {
            return ['install.db.required', []];
        }
        try {
            $c = Db::connect(['host' => Data::str($f, 'host'), 'port' => Data::int($f, 'port', 3306), 'name' => Data::str($f, 'name'), 'user' => Data::str($f, 'user'), 'password' => $password, 'socket' => ''], 6);
            $version = Data::toStr($c->fetchOne('SELECT VERSION()'));
            $maria = stripos($version, 'mariadb') !== false;
            $n = preg_match('/(\d+)\.(\d+)/', (string) preg_replace('/^5\.5\.5-/', '', $version), $m) === 1 ? (int) $m[1] * 100 + (int) $m[2] : 0;
            if ($n < ($maria ? 1006 : 800)) {
                return ['install.db.version', ['version' => $version]];
            }
            $taken = Data::toInt($c->fetchOne('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', [str_replace('_', '\_', $prefix) . '%']));
            if ($taken > 0 && Data::toInt($c->fetchOne('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$prefix . 'users'])) > 0
                && Data::toInt($c->fetchOne('SELECT COUNT(*) FROM `' . $prefix . 'users`')) > 0) {
                return ['install.db.prefix_taken', ['prefix' => $prefix]];
            }
            $probe = $prefix . 'teste_' . bin2hex(random_bytes(3));
            $c->executeStatement("CREATE TABLE `$probe` (id INT PRIMARY KEY) ENGINE=InnoDB");
            $c->executeStatement("DROP TABLE `$probe`");

            return [null, []];
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $key = match (true) {
                str_contains($msg, '1045') => 'install.db.denied',
                str_contains($msg, '1049') => 'install.db.unknown_db',
                str_contains($msg, '1044'), str_contains($msg, '1142') => 'install.db.no_permission',
                str_contains($msg, 'getaddrinfo'), str_contains($msg, 'php_network') => 'install.db.host_unknown',
                default => 'install.db.unreachable',
            };

            return [$key, ['name' => Data::str($f, 'name'), 'host' => Data::str($f, 'host')]];
        }
    }
}
