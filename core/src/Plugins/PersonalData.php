<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Database\Db;
use AgentPress\Forms\Submissions;
use AgentPress\Plugin\Events;
use AgentPress\Support\Data;

/**
 * Dados de uma pessoa nas tabelas dos plugins, achados pelo e-mail. Exportar é com o sistema; apagar é com cada
 * plugin, avisado por um evento, porque só ele sabe se some a linha inteira ou só o nome de quem reservou.
 */
final readonly class PersonalData
{
    private const ROWS = 200;

    public function __construct(private Db $db, private Bus $bus, private Tables $tables)
    {
    }

    /** @return list<array{plugin: string, table: string, rows: list<array<string, mixed>>}> */
    public function find(string $email, string $kind = 'x'): array
    {
        $out = [];
        foreach ($this->db->column('SELECT slug FROM {plugins} ORDER BY slug') as $slug) {
            $slug = Data::toStr($slug);
            foreach ($this->tables->list($slug, $kind) as $t) {
                $rows = $this->mentioning($t, $email);
                if ($rows !== []) {
                    $out[] = ['plugin' => $slug, 'table' => substr($t, (int) strpos($t, '__') + 2), 'rows' => $rows];
                }
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function mentioning(string $table, string $email): array
    {
        $cols = $this->db->column("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json')", [$table]);
        if ($cols === []) {
            return [];
        }
        $where = implode(' OR ', array_map(static fn (mixed $c): string => 'LOWER(CAST(`' . Data::toStr($c) . '` AS CHAR)) LIKE ?', $cols));
        $rows = $this->db->rows("SELECT * FROM `$table` WHERE $where LIMIT " . self::ROWS, array_fill(0, count($cols), Submissions::like($email)));

        return array_values(array_filter($rows, static fn (array $r): bool => Submissions::mentions(implode("\n", array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $r)), $email)));
    }

    /** @return list<string> plugins que guardavam algo e foram avisados */
    public function erase(string $email): array
    {
        $this->bus->emit(Events::PERSON_ERASED, ['email' => $email]);
        // A cópia de antes da migração traria a pessoa de volta.
        $copies = array_unique(array_column($this->find($email, 'z'), 'plugin'));
        $this->db->afterCommit(function () use ($copies): void {
            array_map($this->tables->forgetBackup(...), $copies);
        });

        return array_values(array_unique(array_column($this->find($email), 'plugin')));
    }
}
