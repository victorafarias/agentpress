<?php

declare(strict_types=1);

namespace AgentPress\Database;

use AgentPress\Support\Clock;

/** Aplica os arquivos de core/migrations em ordem, cada um uma única vez, com trava entre processos. */
final readonly class Migrator
{
    private const PARTIAL = 'core:parcial';

    /** Tabela, coluna, índice ou chave que já existe, ou que já foi removida. */
    private const ALREADY_DONE = [1050, 1060, 1061, 1826, 1022, 1091, 1051];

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
                $this->apply($name, self::statements((string) file_get_contents($file), $this->db->prefix()));
                $this->db->insert('migrations', ['scope' => 'core', 'name' => $name, 'applied_at' => Clock::sql()]);
                $this->db->exec('DELETE FROM {migrations} WHERE scope = ?', [self::PARTIAL]);
                $applied[] = $name;
            }

            return $applied;
        });
    }

    /**
     * Mudança de estrutura não volta atrás com transação. Cada comando concluído fica anotado, e uma migração
     * interrompida continua do ponto em que parou.
     *
     * @param list<string> $statements
     */
    private function apply(string $name, array $statements): void
    {
        $done = $this->db->column('SELECT name FROM {migrations} WHERE scope = ?', [self::PARTIAL]);
        $begun = $name . ':inicio';
        $resuming = in_array($begun, $done, true);
        if (!$resuming) {
            // Anotado antes do primeiro comando: sem isto, uma tabela que já existe seria sempre um erro.
            $this->db->insert('migrations', ['scope' => self::PARTIAL, 'name' => $begun, 'applied_at' => Clock::sql()]);
        }
        foreach ($statements as $i => $sql) {
            // O resumo do comando entra no nome: se a migração for corrigida depois de falhar, o trecho corrigido roda.
            $step = $name . ':' . $i . ':' . substr(md5($sql), 0, 8);
            if (in_array($step, $done, true)) {
                continue;
            }
            try {
                $this->db->conn()->executeStatement($sql);
            } catch (\Doctrine\DBAL\Exception\DriverException $e) {
                // O processo pode ter caído entre executar e anotar: só o primeiro comando da retomada pode já estar feito.
                if (!$resuming || !in_array($e->getCode(), self::ALREADY_DONE, true)) {
                    // Erro de verdade, e não queda: a próxima tentativa também precisa vê-lo.
                    $this->db->exec('DELETE FROM {migrations} WHERE scope = ? AND name = ?', [self::PARTIAL, $begun]);
                    throw $e;
                }
            }
            $resuming = false;
            $this->db->insert('migrations', ['scope' => self::PARTIAL, 'name' => $step, 'applied_at' => Clock::sql()]);
        }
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
        $sql = (string) preg_replace('/\b(CREATE TABLE|ALTER TABLE|REFERENCES|UPDATE|FROM) ap_/', '$1 ' . $prefix, $sql);
        if ($prefix !== 'ap_') {
            // Nomes de chave estrangeira são únicos no banco inteiro, então levam o prefixo.
            $sql = (string) preg_replace('/\bCONSTRAINT (fk_\w+)/', 'CONSTRAINT ' . $prefix . '$1', $sql);
        }

        return array_values(array_filter(array_map(trim(...), preg_split('/;\s*$/m', $sql) ?: []), static fn (string $s): bool => $s !== ''));
    }
}
