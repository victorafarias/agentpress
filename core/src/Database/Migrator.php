<?php

declare(strict_types=1);

namespace AgentPress\Database;

use AgentPress\Support\Clock;

/** Aplica os arquivos de core/migrations em ordem, cada um uma única vez, com trava entre processos. */
final readonly class Migrator
{
    public function __construct(private Db $db, private string $migrationsDir)
    {
    }

    /** @return list<string> nomes aplicados agora */
    public function run(): array
    {
        return $this->db->lock('migrations', 30, function (): array {
            $this->db->exec("CREATE TABLE IF NOT EXISTS {migrations} (
  scope        VARCHAR(64)  NOT NULL COMMENT 'core ou slug do plugin',
  name         VARCHAR(120) NOT NULL,
  applied_at   DATETIME     NOT NULL,
  PRIMARY KEY (scope, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done = $this->db->column("SELECT name FROM {migrations} WHERE scope = 'core'");
            $applied = [];
            foreach ($this->files() as $name => $file) {
                if (in_array($name, $done, true)) {
                    continue;
                }
                foreach (self::statements((string) file_get_contents($file), $this->db->prefix()) as $sql) {
                    $this->db->conn()->executeStatement($sql);
                }
                $this->db->insert('migrations', ['scope' => 'core', 'name' => $name, 'applied_at' => Clock::sql()]);
                $applied[] = $name;
            }

            return $applied;
        });
    }

    /** @return list<string> */
    public function pending(): array
    {
        $done = $this->db->column("SELECT name FROM {migrations} WHERE scope = 'core'");

        return array_values(array_diff(array_keys($this->files()), array_filter($done, is_string(...))));
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $out = [];
        foreach (glob($this->migrationsDir . '/*.sql') ?: [] as $f) {
            $out[basename($f, '.sql')] = $f;
        }
        ksort($out);

        return $out;
    }

    /** @return list<string> */
    public static function statements(string $sql, string $prefix): array
    {
        $sql = (string) preg_replace('/^--.*$/m', '', $sql);
        // Só identificadores: nomes de tabela e de restrição. Comentários de coluna citam ap_ como texto.
        $sql = (string) preg_replace('/\b(CREATE TABLE|ALTER TABLE|REFERENCES) ap_/', '$1 ' . $prefix, $sql);
        if ($prefix !== 'ap_') {
            // Nomes de chave estrangeira são únicos no banco inteiro, então levam o prefixo.
            $sql = (string) preg_replace('/\bCONSTRAINT (fk_\w+)/', 'CONSTRAINT ' . $prefix . '$1', $sql);
        }

        return array_values(array_filter(array_map(trim(...), preg_split('/;\s*$/m', $sql) ?: []), static fn (string $s): bool => $s !== ''));
    }
}
