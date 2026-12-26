<?php

declare(strict_types=1);

namespace AgentPress\System;

/**
 * O PHP da linha de comando na mesma versão que atende o site, para o comando do agendador. Na hospedagem, "php" sozinho
 * costuma ser outra versão, e a pasta que o próprio PHP informa também pode ser: com uma mais antiga, o agendador falha
 * sem avisar. Por isso o caminho só serve sem ressalva quando ele mesmo diz a versão.
 */
final class PhpCli
{
    /** A versão no nome da pasta: /opt/alt/php83, /opt/cpanel/ea-php83, /opt/plesk/php/8.3, /usr/local/lsws/lsphp83. */
    private const IN_FOLDER = '#(php/?)(\d)(\.?)(\d{1,2})(?=\D|$)#i';

    /** @param (\Closure(string): bool)|null $executable */
    public static function path(int $major = PHP_MAJOR_VERSION, int $minor = PHP_MINOR_VERSION, ?string $binary = null, ?string $folder = null, ?\Closure $executable = null): string
    {
        // Fora da pasta permitida pela hospedagem, a pergunta gera aviso e a resposta é não.
        $executable ??= static fn (string $f): bool => @is_executable($f);
        $dotted = $major . '.' . $minor;
        $named = [];
        $plain = [];
        foreach (array_unique([dirname($binary ?? PHP_BINARY), $folder ?? PHP_BINDIR]) as $dir) {
            $right = (string) preg_replace(self::IN_FOLDER, '${1}' . $major . '${3}' . $minor, $dir, -1, $n);
            $named[] = $right . '/php' . $dotted;
            if ($n > 0) {
                $named[] = $right . '/php';
            } else {
                $plain[] = $dir . '/php';
            }
        }
        $known = ['/usr/bin/php' . $dotted, "/opt/alt/php$major$minor/usr/bin/php", "/opt/cpanel/ea-php$major$minor/root/usr/bin/php", "/opt/plesk/php/$dotted/bin/php"];
        foreach ([...$named, ...$known, ...$plain] as $f) {
            if ($executable($f)) {
                return $f;
            }
        }

        return 'php';
    }
}
