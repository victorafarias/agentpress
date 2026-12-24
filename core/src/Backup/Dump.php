<?php

declare(strict_types=1);

namespace AgentPress\Backup;

use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * O banco em um arquivo de linhas JSON: para cada tabela, uma linha com a estrutura e uma por registro.
 * Os nomes vão sem o prefixo da instalação, e a estrutura serve tanto em MySQL quanto em MariaDB.
 */
final readonly class Dump
{
    /** Ligadas ao navegador ou ao minuto: recomeçam vazias no site restaurado. */
    private const STRUCTURE_ONLY = ['sessions', 'rate_limits', 'idempotency_keys', 'oauth_codes'];

    /** Tarefas ainda por fazer entram, como publicações agendadas. E-mails não: sairiam duas vezes. */
    private const FILTERS = ['jobs' => "status = 'queued' AND type NOT LIKE 'system.%' AND type <> 'mail.send'"];

    public function __construct(private Db $db, private Config $config, private Paths $paths)
    {
    }

    /** @return array{tables: int, rows: int} */
    public function write(string $file): array
    {
        $out = @gzopen($file, 'wb6');
        if ($out === false) {
            throw new \RuntimeException('Não foi possível gravar a cópia do banco.');
        }
        // Conexão à parte: a leitura é de um só instante, mesmo com gente usando o site, e não ocupa a memória.
        $conn = Db::connect($this->config->database());
        $pdo = $conn->getNativeConnection();
        if (!$pdo instanceof \PDO) {
            throw new \LogicException('Conexão inesperada.');
        }
        $rows = 0;
        try {
            $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
            $pdo->setAttribute(Data::toInt(constant(PHP_VERSION_ID >= 80400 ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')), false);
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $tables = $this->tables();
            foreach ($tables as $name => $t) {
                self::line($out, ['table' => $name, 'columns' => $t['columns'], 'binary' => $t['binary'], 'create' => $t['create']]);
                if (in_array($name, self::STRUCTURE_ONLY, true)) {
                    continue;
                }
                $select = implode(', ', array_map(static fn (string $c): string => "`$c`", $t['columns']));
                $binary = array_flip($t['binary']);
                $st = $pdo->query("SELECT $select FROM `" . $this->db->prefix() . $name . '`' . (isset(self::FILTERS[$name]) ? ' WHERE ' . self::FILTERS[$name] : ''));
                while ($st !== false && is_array($row = $st->fetch(\PDO::FETCH_NUM))) {
                    self::line($out, array_map(static fn (mixed $v, int|string $i): mixed => $v !== null && isset($binary[$i]) ? base64_encode(Data::toStr($v)) : $v, $row, array_keys($row)));
                    ++$rows;
                }
                $st = null;
            }
            self::line($out, ['end' => ['tables' => count($tables), 'rows' => $rows]]);
        } finally {
            $conn->close();
            if (!gzclose($out)) {
                throw new \RuntimeException('Acabou o espaço em disco.');
            }
        }

        return ['tables' => count($tables), 'rows' => $rows];
    }

    /**
     * Tabelas desta instalação, do núcleo e dos plugins. O banco pode ter outros sistemas.
     *
     * @return array<string, array{columns: list<string>, binary: list<int>, create: string}>
     */
    private function tables(): array
    {
        $core = [];
        foreach (glob($this->paths->root . '/core/migrations/*.sql') ?: [] as $f) {
            preg_match_all('/^CREATE TABLE ap_(\w+)/m', (string) file_get_contents($f), $m);
            array_push($core, ...$m[1]);
        }
        $core[] = 'migrations';
        $prefix = $this->db->prefix();
        $out = [];
        foreach ($this->db->column('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ? ORDER BY TABLE_NAME', [addcslashes($prefix, '%_\\') . '%']) as $full) {
            $name = substr(Data::toStr($full), strlen($prefix));
            // x_ são as tabelas de plugins em uso. As de ensaio (y_) e as cópias (z_) não vão.
            if (!in_array($name, $core, true) && !str_starts_with($name, 'x_')) {
                continue;
            }
            $columns = $binary = [];
            foreach ($this->db->rows("SELECT COLUMN_NAME AS n, DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION", [$full]) as $c) {
                if (preg_match('/binary|blob|bit/', Data::str($c, 't')) === 1) {
                    $binary[] = count($columns);
                }
                $columns[] = Data::str($c, 'n');
            }
            $create = Data::toStr(array_values($this->db->row('SHOW CREATE TABLE `' . $prefix . $name . '`') ?? [])[1] ?? '');
            $out[$name] = ['columns' => $columns, 'binary' => $binary, 'create' => self::neutral($create, $prefix)];
        }

        return $out;
    }

    /** Tira da estrutura o prefixo e o que só um dos bancos entende. localized() desfaz a primeira parte. */
    public static function neutral(string $create, string $prefix): string
    {
        $p = preg_quote($prefix, '/');
        $create = (string) preg_replace(['/^CREATE TABLE `' . $p . '/', '/\bREFERENCES `' . $p . '/'], ['CREATE TABLE `{ap}', 'REFERENCES `{ap}'], $create);
        // Nome de chave do núcleo é sempre fk_: o prefixo só entra quando não é o padrão (Migrator::statements).
        $create = (string) preg_replace_callback('/\bCONSTRAINT `(' . $p . ')?(fk_)?/', static fn (array $m): string => 'CONSTRAINT `' . (($m[2] ?? '') !== '' ? '{fk}fk_' : (($m[1] ?? '') !== '' ? '{ap}' : '')), $create);
        // O MariaDB guarda JSON como texto com uma conferência; o MySQL tem tipo próprio e aceita os dois nomes.
        $create = (string) preg_replace("/\\blongtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin((?: (?:NOT NULL|NULL|DEFAULT NULL|COMMENT '(?:[^'\\\\]|''|\\\\.)*'))*) CHECK \\(json_valid\\(`\\w+`\\)\\)/", 'json$1', $create);

        // Ordenações que só existem em um dos dois.
        return (string) preg_replace('/utf8mb4_(?:0900_ai_ci|uca1400_ai_ci)/', 'utf8mb4_unicode_ci', $create);
    }

    public static function localized(string $create, string $prefix): string
    {
        return str_replace(['{fk}', '{ap}'], [$prefix === 'ap_' ? '' : $prefix, $prefix], $create);
    }

    /** @param resource $out */
    private static function line($out, mixed $v): void
    {
        $s = Json::encode($v) . "\n";
        if (gzwrite($out, $s) !== strlen($s)) {
            throw new \RuntimeException('Acabou o espaço em disco.');
        }
    }
}
