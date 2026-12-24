<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Database\Db;
use AgentPress\Kernel\Paths;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\System\DailyTask;

/**
 * Tabelas próprias dos plugins. Mudança de estrutura no MySQL não volta atrás com transação, então:
 *
 * - y_: cópia em que a versão candidata é ensaiada, com as migrações dela já aplicadas;
 * - z_: cópia feita logo antes de migrar as tabelas de verdade (x_), para voltar se der errado.
 */
final readonly class Tables implements DailyTask
{
    /** A cópia de antes da migração serve para voltar de um defeito; depois disto, só guardaria dados antigos. */
    private const KEEP_COPY = '-30 days';

    /** Linhas levadas para o ensaio. A cópia de segurança leva todas. */
    private const TRIAL_ROWS = 20_000;
    private const MAX_BYTES = 500_000_000;

    public function __construct(private Db $db, private Paths $paths)
    {
    }

    /** @return list<string> nomes completos */
    public function list(string $slug, string $kind = 'x'): array
    {
        return array_map(Data::toStr(...), $this->db->column('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ? ORDER BY TABLE_NAME', [addcslashes($this->prefix($slug, $kind), '%_\\') . '%']));
    }

    private function prefix(string $slug, string $kind): string
    {
        return ActivePlugin::tablePrefix($slug, $this->db->prefix(), $kind);
    }

    /** @return array<string, string> migrações da versão que ainda não rodaram: nome => arquivo */
    public function pending(ActivePlugin $p): array
    {
        $done = $this->db->column('SELECT name FROM {migrations} WHERE scope = ?', [$p->slug]);
        $out = [];
        foreach (array_keys($p->files) as $f) {
            if (preg_match('#^migrations/([a-z0-9_-]+)\.sql$#D', $f, $m) === 1 && !in_array($m[1], $done, true)) {
                $out[$m[1]] = $p->dir . '/' . $f;
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** Monta as tabelas de ensaio da candidata e aplica nelas as migrações pendentes. As de verdade não são tocadas. */
    public function rehearse(ActivePlugin $p): void
    {
        $this->drop($p->slug, 'y');
        $this->copy($p->slug, 'x', 'y', self::TRIAL_ROWS);
        try {
            $this->apply($p, 'y');
        } catch (ToolError $e) {
            $this->drop($p->slug, 'y');
            throw $e;
        }
    }

    /**
     * Aplica as migrações nas tabelas de verdade, depois de copiá-las. Falhou no meio: tudo volta a ser como era.
     *
     * @return list<string> migrações aplicadas
     */
    public function migrate(ActivePlugin $p): array
    {
        $pending = $this->pending($p);
        if ($pending === []) {
            return [];
        }
        $size = $this->db->int('SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ?', [addcslashes($this->prefix($p->slug, 'x'), '%_\\') . '%']);
        if ($size > self::MAX_BYTES) {
            throw new ToolError('plugin_tables_too_big', ['size' => intdiv($size, 1_000_000)]);
        }
        $this->drop($p->slug, 'z');
        $this->copy($p->slug, 'x', 'z');
        // Anotado antes de migrar: se o processo morrer no meio, ainda se sabe o que a cópia guarda.
        $this->note($p->slug, ['tables' => count($this->list($p->slug)), 'migrations' => array_keys($pending), 'at' => Clock::sql()]);
        try {
            $this->apply($p, 'x');
        } catch (\Throwable $e) {
            $this->restore($p->slug);
            throw $e;
        }

        return array_keys($pending);
    }

    /** Volta as tabelas ao que eram antes da última migração. O que foi gravado depois dela se perde. */
    public function restore(string $slug): bool
    {
        $note = $this->noted($slug);
        if ($note === []) {
            return false;
        }
        $this->drop($slug, 'x');
        $this->copy($slug, 'z', 'x');
        foreach (Data::strings($note, 'migrations') as $m) {
            $this->db->exec('DELETE FROM {migrations} WHERE scope = ? AND name = ?', [$slug, $m]);
        }
        $this->forgetBackup($slug);

        return true;
    }

    /** @return array<string, mixed> cópia guardada: quando foi feita e o que veio depois dela */
    public function noted(string $slug): array
    {
        return Json::map(@file_get_contents($this->noteFile($slug)) ?: '');
    }

    public function forgetBackup(string $slug): void
    {
        $this->drop($slug, 'z');
        @unlink($this->noteFile($slug));
    }

    public function daily(): void
    {
        foreach (glob($this->paths->storage('plugins/copias') . '/*.json') ?: [] as $f) {
            $slug = basename($f, '.json');
            if (Data::str($this->noted($slug), 'at') < Clock::sql(self::KEEP_COPY)) {
                $this->forgetBackup($slug);
            }
        }
    }

    /** @param array<string, mixed> $note */
    private function note(string $slug, array $note): void
    {
        file_put_contents($this->noteFile($slug), Json::encode($note));
    }

    private function noteFile(string $slug): string
    {
        return $this->paths->storage('plugins/copias') . '/' . $slug . '.json';
    }

    private function apply(ActivePlugin $p, string $kind): void
    {
        foreach ($this->pending($p) as $name => $file) {
            foreach (self::statements((string) file_get_contents($file)) as [$line, $sql]) {
                $full = (string) preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn (array $m): string => '`' . $this->prefix($p->slug, $kind) . $m[1] . '`', $sql);
                try {
                    $this->db->conn()->executeStatement($full);
                } catch (\Doctrine\DBAL\Exception $e) {
                    throw new ToolError('plugin_migration_failed', ['file' => "migrations/$name.sql", 'line' => $line, 'problem' => mb_substr(str_replace($this->prefix($p->slug, $kind), '', (string) preg_replace('/^An exception occurred while executing a query: /', '', $e->getMessage())), 0, 400)]);
                }
            }
            if ($kind === 'x') {
                $this->db->insert('migrations', ['scope' => $p->slug, 'name' => $name, 'applied_at' => Clock::sql()]);
            }
        }
    }

    /** @return list<array{int, string}> linha em que começa e comando */
    public static function statements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', str_replace("\r", '', $sql));
        $out = [];
        $at = 0;
        foreach (preg_split('/;[ \t]*(?:\n|$)/', $sql, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [] as [$s, $at]) {
            $lead = strlen($s) - strlen(ltrim($s));
            if (trim($s) !== '') {
                $out[] = [substr_count(substr($sql, 0, $at + $lead), "\n") + 1, trim($s)];
            }
        }

        return $out;
    }

    public function drop(string $slug, string $kind): void
    {
        $tables = $this->list($slug, $kind);
        if ($tables !== []) {
            $this->free(fn () => $this->db->conn()->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', array_map(static fn (string $t): string => "`$t`", $tables))));
        }
    }

    private function copy(string $slug, string $from, string $to, int $limit = 0): void
    {
        [$a, $b] = [$this->prefix($slug, $from), $this->prefix($slug, $to)];
        $this->free(function () use ($slug, $from, $a, $b, $limit): void {
            foreach ($this->list($slug, $from) as $t) {
                $create = Data::toStr(array_values($this->db->row("SHOW CREATE TABLE `$t`") ?? [])[1] ?? '');
                // Troca também o nome das chaves estrangeiras, que é único no banco inteiro e começa pelo da tabela.
                $this->db->conn()->executeStatement(str_replace('`' . $a, '`' . $b, $create));
                $copy = $b . substr($t, strlen($a));
                $cols = implode(', ', array_map(static fn (mixed $c): string => '`' . Data::toStr($c) . '`', $this->db->column("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION", [$t])));
                $this->db->conn()->executeStatement("INSERT INTO `$copy` ($cols) SELECT $cols FROM `$t`" . ($limit > 0 ? " LIMIT $limit" : ''));
            }
        });
    }

    /** @param \Closure(): mixed $fn */
    private function free(\Closure $fn): void
    {
        $this->db->conn()->executeStatement('SET foreign_key_checks = 0');
        try {
            $fn();
        } finally {
            $this->db->conn()->executeStatement('SET foreign_key_checks = 1');
        }
    }
}
