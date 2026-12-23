<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Migrator;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;

/** As migrações, juntas, produzem exatamente o que docs/esquema.sql descreve. */
final class SchemaTest extends IntegrationTestCase
{
    public function testRunningAgainChangesNothing(): void
    {
        $m = self::$site->get(Migrator::class);
        self::assertSame([], $m->pending());
        self::assertSame([], $m->run());
    }

    public function testMatchesTheReferenceSchema(): void
    {
        $pdo = Site::pdo();
        $ref = self::$site->database . '_ref';
        $pdo->exec("CREATE DATABASE `$ref` CHARACTER SET utf8mb4");
        try {
            $pdo->exec("USE `$ref`");
            foreach (Migrator::statements((string) file_get_contents(dirname(__DIR__, 2) . '/docs/esquema.sql'), 'ap_') as $sql) {
                $pdo->exec($sql);
            }
            self::assertSame($this->describe($pdo, $ref), $this->describe($pdo, self::$site->database));
        } finally {
            $pdo->exec("DROP DATABASE `$ref`");
        }
    }

    /** @return array<string, list<string>> */
    private function describe(\PDO $pdo, string $db): array
    {
        $out = [];
        foreach ([
            "SELECT TABLE_NAME, CONCAT_WS('|', COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COALESCE(COLUMN_DEFAULT, 'NULL'), COALESCE(COLLATION_NAME, ''), EXTRA) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?",
            "SELECT TABLE_NAME, CONCAT_WS('|', 'IX', INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE, INDEX_TYPE) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ?",
            "SELECT k.TABLE_NAME, CONCAT_WS('|', 'FK', k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE) FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL",
        ] as $sql) {
            $st = $pdo->prepare($sql);
            $st->execute([$db]);
            foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
                $out[(string) $r[0]][] = (string) $r[1];
            }
        }
        ksort($out);
        array_walk($out, static function (array &$l): void { sort($l); });

        return $out;
    }
}
