<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\System\PhpCli;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O comando do agendador precisa do PHP que atende o site, e não do primeiro que aparecer. */
final class PhpCliTest extends TestCase
{
    /** @param list<string> $installed */
    #[DataProvider('servers')]
    public function testFindsThePhpOfTheSite(string $binary, string $folder, array $installed, string $expected): void
    {
        self::assertSame($expected, PhpCli::path(8, 3, $binary, $folder, static fn (string $f): bool => in_array($f, $installed, true)));
    }

    /** @return iterable<string, array{string, string, list<string>, string}> */
    public static function servers(): iterable
    {
        $alt = ['/opt/alt/php82/usr/bin/php', '/opt/alt/php83/usr/bin/php', '/usr/bin/php'];
        yield 'Hostinger: o PHP informa a pasta de outra versão' => ['/opt/alt/php82/usr/bin/lsphp', '/opt/alt/php82/usr/bin', $alt, '/opt/alt/php83/usr/bin/php'];
        yield 'só a pasta de compilação é de outra versão' => ['/usr/local/bin/lsphp', '/opt/alt/php82/usr/bin', $alt, '/opt/alt/php83/usr/bin/php'];
        yield 'a pasta não diz a versão, e a certa está no lugar de costume' => ['/usr/bin/lsphp', '/usr/bin', $alt, '/opt/alt/php83/usr/bin/php'];
        yield 'só existe o de outra versão' => ['/opt/alt/php82/usr/bin/lsphp', '/opt/alt/php82/usr/bin', ['/opt/alt/php82/usr/bin/php'], 'php'];
        yield 'cPanel' => ['/opt/cpanel/ea-php83/root/usr/sbin/php-fpm', '/opt/cpanel/ea-php83/root/usr/bin', ['/opt/cpanel/ea-php83/root/usr/bin/php', '/usr/bin/php'], '/opt/cpanel/ea-php83/root/usr/bin/php'];
        yield 'Plesk' => ['/opt/plesk/php/8.3/sbin/php-fpm', '/opt/plesk/php/8.3/bin', ['/opt/plesk/php/8.3/bin/php', '/usr/bin/php'], '/opt/plesk/php/8.3/bin/php'];
        yield 'OpenLiteSpeed' => ['/usr/local/lsws/lsphp83/bin/lsphp', '/usr/local/lsws/lsphp83/bin', ['/usr/local/lsws/lsphp83/bin/php', '/usr/bin/php'], '/usr/local/lsws/lsphp83/bin/php'];
        yield 'Debian e Ubuntu' => ['/usr/sbin/php-fpm8.3', '/usr/bin', ['/usr/bin/php', '/usr/bin/php8.3'], '/usr/bin/php8.3'];
        yield 'imagem oficial' => ['/usr/local/sbin/php-fpm', '/usr/local/bin', ['/usr/local/bin/php'], '/usr/local/bin/php'];
        yield 'nada ao alcance do site' => ['', '/usr/bin', [], 'php'];
    }
}
