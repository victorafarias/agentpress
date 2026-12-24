<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

/**
 * Acha, em um comando de migração, tabela que não é do plugin. As dele vêm entre chaves e são trocadas pelo
 * nome completo; qualquer outro nome, onde o SQL espera uma tabela, seria de outra parte do site.
 */
final class MigrationSql
{
    private const NAME = '`?([a-z_][a-z0-9_$.]*)`?';

    public static function foreignTable(string $sql, string $sitePrefix): ?string
    {
        $s = (string) preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.)*\"/", "''", $sql);
        foreach ([
            '/^(?:CREATE|ALTER|DROP)\s+TABLE\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?' . self::NAME . '/i',
            '/^UPDATE\s+(?:LOW_PRIORITY\s+|IGNORE\s+)*' . self::NAME . '/i',
            '/^(?:CREATE\s+(?:UNIQUE\s+|FULLTEXT\s+)?|DROP\s+)INDEX\s+\S+\s+ON\s+' . self::NAME . '/i',
            '/^CREATE\s+TABLE\b[^(]*\bLIKE\s+' . self::NAME . '/i',
            '/\b(?:INTO|FROM|JOIN|REFERENCES)\s+' . self::NAME . '/i',
            '/\bRENAME\s+(?:TO\s+|AS\s+)?(?!COLUMN\b|INDEX\b|KEY\b)' . self::NAME . '/i',
        ] as $rx) {
            if (preg_match($rx, $s, $m) === 1) {
                return $m[1];
            }
        }
        // A segunda tabela em diante de uma lista: FROM {a}, outra  ou  UPDATE {a}, outra SET
        preg_match_all('/\bFROM\s+([^()]*?)(?=\bWHERE\b|\bJOIN\b|\bGROUP\b|\bORDER\b|\bLIMIT\b|\bUNION\b|[()]|$)|^UPDATE\s+(.*?)\bSET\b/is', $s, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            foreach (array_slice(explode(',', $m[2] ?? $m[1] ?? ''), 1) as $part) {
                if (preg_match('/^\s*' . self::NAME . '/i', $part, $x) === 1) {
                    return $x[1];
                }
            }
        }

        // Rede por baixo das anteriores: nenhum nome com o prefixo das tabelas do site.
        return preg_match('/\b' . preg_quote($sitePrefix, '/') . '\w+/i', $s, $m) === 1 ? $m[0] : null;
    }
}
