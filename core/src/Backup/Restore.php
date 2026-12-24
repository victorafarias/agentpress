<?php

declare(strict_types=1);

namespace AgentPress\Backup;

use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Recria um site a partir de uma cópia, em um banco sem tabelas com o mesmo prefixo. Anda por etapas:
 * arquivos, conferência de cada um e, só então, o banco. Interrompida, continua de onde parou.
 */
final readonly class Restore
{
    private const BATCH_ROWS = 200;
    private const BATCH_BYTES = 2_000_000;

    public function __construct(private Paths $paths, private string $tar)
    {
    }

    /**
     * Lê a ficha da cópia, sem extrair nada.
     *
     * @return array{version: string, name: string, url: string, created_at: string, media: bool, key: string}
     *
     * @throws RestoreError
     */
    public function info(): array
    {
        $in = @fopen($this->tar, 'rb');
        if ($in === false) {
            throw new RestoreError('unreadable');
        }
        try {
            $e = Tar::entry($in, 0);
            $s = $e === null || $e['name'] !== 'site.json' ? [] : Json::map(Tar::text($in, $e));
        } catch (\RuntimeException) {
            $s = [];
        } finally {
            fclose($in);
        }
        if (Data::int($s, 'format') < 1 || strlen((string) base64_decode(Data::str($s, 'key'), true)) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RestoreError('not_a_backup');
        }
        if (Data::int($s, 'format') > Backups::FORMAT || version_compare(Data::str($s, 'version'), Version::CURRENT, '>')) {
            throw new RestoreError('newer', ['version' => Data::str($s, 'version'), 'current' => Version::CURRENT]);
        }

        return ['version' => Data::str($s, 'version'), 'name' => Data::str($s, 'name'), 'url' => Data::str($s, 'url'), 'created_at' => Data::str($s, 'created_at'), 'media' => Data::bool($s, 'media', true), 'key' => Data::str($s, 'key')];
    }

    /**
     * Avança até acabar o tempo.
     *
     * @return int de 0 a 100; 100 quando tudo está no lugar
     *
     * @throws RestoreError
     */
    public function step(Config $config, float $seconds): int
    {
        $end = microtime(true) + $seconds;
        $lock = fopen($this->work('trava'), 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            // Outra aba, ou a requisição anterior que ainda não terminou.
            return Data::int(Json::map(@file_get_contents($this->work('estado.json')) ?: ''), 'done');
        }
        try {
            return $this->advance($config, $end);
        } finally {
            fclose($lock);
        }
    }

    private function advance(Config $config, float $end): int
    {
        $s = Json::map(@file_get_contents($this->work('estado.json')) ?: '') + ['phase' => 'files', 'at' => 0];
        // Sempre ao menos um trecho por chamada, ou um servidor lento nunca sairia do lugar.
        do {
            $s = match ($s['phase']) {
                'files' => $this->files($s, $end),
                'check' => $this->check(),
                'database' => $this->database($config, $s, $end),
                default => $s,
            };
        } while ($s['phase'] !== 'done' && microtime(true) < $end);
        $done = match ($s['phase']) {
            'files' => (int) (60 * Data::int($s, 'at') / max(1, (int) filesize($this->tar))),
            'check' => 60,
            'database' => 60 + (int) (39 * min(1, Data::int($s, 'at') / max(1, Data::int($s, 'guess', 1)))),
            default => 100,
        };
        $this->save(['done' => $done] + $s);

        return $done;
    }

    /** Apaga o que só servia ao trabalho de restaurar. */
    public function clean(): void
    {
        foreach (['estado.json', 'banco.jsonl.gz', 'conferencia.sha256', 'feitos.sha256', 'trava'] as $f) {
            @unlink($this->work($f));
        }
        @rmdir($this->paths->storage('restauracao'));
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function files(array $s, float $end): array
    {
        $in = fopen($this->tar, 'rb');
        $done = fopen($this->work('feitos.sha256'), 'ab');
        if ($in === false || $done === false) {
            throw new RestoreError('unreadable');
        }
        try {
            $at = Data::int($s, 'at');
            for ($n = 0; ($e = Tar::entry($in, $at)) !== null; $at = $e['next'], ++$n) {
                if ($n > 0 && microtime(true) > $end) {
                    fflush($done);

                    return $this->save(['phase' => 'files', 'at' => $at]);
                }
                $to = $this->target($e['name']);
                if ($to === null) {
                    continue;
                }
                if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0o755, true) && !is_dir(dirname($to))) {
                    throw new RestoreError('folder', ['folder' => basename(dirname($to))]);
                }
                fwrite($done, Tar::extract($in, $e, $to) . '  ' . $e['name'] . "\n");
            }
            fflush($done);
        } catch (RestoreError $e) {
            throw $e;
        } catch (\RuntimeException) {
            throw new RestoreError('damaged');
        } finally {
            fclose($in);
            fclose($done);
        }

        return $this->save(['phase' => 'check']);
    }

    /** Onde fica cada item. Nome fora do esperado é recusado: a cópia pode ter sido montada por outra pessoa. */
    private function target(string $name): ?string
    {
        if ($name === 'site.json') {
            return null;
        }
        if ($name === 'banco.jsonl.gz' || $name === 'conferencia.sha256') {
            return $this->work($name);
        }
        $roots = Backups::roots($this->paths);
        if (preg_match('#^(' . implode('|', array_keys($roots)) . ')(/[^\\\\\x00-\x1F]+)$#D', $name, $m) !== 1 || preg_match('#(^|/)(\.|\.\.)?(/|$)#D', $name) === 1) {
            throw new RestoreError('damaged');
        }
        // Só esta pasta é servida direto pelo servidor web.
        if ($m[1] === 'media' && preg_match('/\.(php\d?|phtml|phar|pl|py|cgi|sh|htaccess)$/iD', $name) === 1) {
            throw new RestoreError('damaged');
        }

        return $roots[$m[1]] . $m[2];
    }

    /**
     * Todos os arquivos chegaram, e iguais aos que saíram.
     *
     * @return array<string, mixed>
     */
    private function check(): array
    {
        $sum = @file($this->work('conferencia.sha256'), FILE_IGNORE_NEW_LINES) ?: throw new RestoreError('damaged');
        $have = array_fill_keys(file($this->work('feitos.sha256'), FILE_IGNORE_NEW_LINES) ?: [], true);
        foreach ($sum as $line) {
            if (!isset($have[$line])) {
                throw new RestoreError('damaged');
            }
        }

        return $this->save(['phase' => 'database', 'at' => 0, 'rows' => 0]);
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function database(Config $config, array $s, float $end): array
    {
        $conn = Db::connect($config->database());
        $in = gzopen($this->work('banco.jsonl.gz'), 'rb');
        if ($in === false) {
            throw new RestoreError('damaged');
        }
        // As tabelas se referem umas às outras em círculo; a cópia já foi conferida inteira.
        $conn->executeStatement("SET foreign_key_checks = 0, unique_checks = 0, sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
        $at = Data::int($s, 'at');
        gzseek($in, $at);
        $table = Data::map($s, 'table');
        $rows = Data::int($s, 'rows');
        $batch = [];
        $bytes = 0;
        // O tamanho descompactado vem no fim do arquivo; serve só para mostrar o andamento.
        $guess = Data::toInt((unpack('V', (string) file_get_contents($this->work('banco.jsonl.gz'), false, null, max(0, (int) filesize($this->work('banco.jsonl.gz')) - 4))) ?: [1 => 0])[1]);
        try {
            while (is_string($line = gzgets($in))) {
                $v = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
                if (!is_array($v)) {
                    throw new RestoreError('damaged');
                }
                if ($line[0] === '[') {
                    foreach (Data::list($table, 'binary') as $i) {
                        $i = Data::toInt($i);
                        $v[$i] = is_string($v[$i] ?? null) ? base64_decode($v[$i], true) : null;
                    }
                    $batch[] = array_values($v);
                    $bytes += strlen($line);
                    if (count($batch) < self::BATCH_ROWS && $bytes < self::BATCH_BYTES) {
                        continue;
                    }
                    $rows += self::store($conn, $config, $table, $batch);
                    [$batch, $bytes] = [[], 0];
                } else {
                    $rows += self::store($conn, $config, $table, $batch);
                    [$batch, $bytes] = [[], 0];
                    $v = Data::toMap($v);
                    if (isset($v['end'])) {
                        if (Data::int($v, 'end.rows') !== $rows) {
                            throw new RestoreError('damaged');
                        }

                        return $this->save(['phase' => 'done']);
                    }
                    $table = ['table' => Data::str($v, 'table'), 'columns' => Data::strings($v, 'columns'), 'binary' => Data::list($v, 'binary')];
                    if (preg_match('/^\w+$/D', $table['table']) !== 1 || preg_match('/[`\\\\\x00-\x1F]/', implode('', $table['columns'])) === 1) {
                        throw new RestoreError('damaged');
                    }
                    $conn->executeStatement((string) preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', Dump::localized(Data::str($v, 'create'), $config->prefix())));
                }
                if (microtime(true) > $end) {
                    return $this->save(['phase' => 'database', 'at' => gztell($in), 'table' => $table, 'rows' => $rows, 'guess' => $guess]);
                }
            }
        } catch (\JsonException) {
            throw new RestoreError('damaged');
        } finally {
            gzclose($in);
            $conn->close();
        }
        // Acabou sem a linha de fechamento: falta um pedaço.
        throw new RestoreError('damaged');
    }

    /**
     * @param array<string, mixed> $table
     * @param list<list<mixed>> $batch
     */
    private static function store(\Doctrine\DBAL\Connection $conn, Config $config, array $table, array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        $columns = Data::strings($table, 'columns');
        $one = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
        // REPLACE e não INSERT: se o processo cair entre gravar e anotar, o trecho repetido não duplica.
        $conn->executeStatement('REPLACE INTO `' . $config->prefix() . Data::str($table, 'table') . '` (`' . implode('`,`', $columns) . '`) VALUES ' . implode(',', array_fill(0, count($batch), $one)), array_merge(...$batch));

        return count($batch);
    }

    private function work(string $file): string
    {
        return $this->paths->storage('restauracao') . '/' . $file;
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function save(array $s): array
    {
        $f = $this->work('estado.json');
        if (file_put_contents($f . '.tmp', Json::encode($s)) === false || !rename($f . '.tmp', $f)) {
            throw new RestoreError('no_space');
        }

        return $s;
    }
}
