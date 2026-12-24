<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Database\Db;
use AgentPress\Database\LockBusy;
use AgentPress\Plugins\ActivePlugin;

/** As tabelas do plugin. O SQL cita as tabelas entre chaves ({bookings}); valores vão sempre por parâmetro. */
final readonly class Database
{
    /** @internal */
    public function __construct(private Db $db, private ActivePlugin $plugin)
    {
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        return $this->guard(fn (): array => $this->db->rows($this->sql($sql), $params));
    }

    /**
     * @param list<mixed> $params
     *
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $params = []): ?array
    {
        return $this->guard(fn (): ?array => $this->db->row($this->sql($sql), $params));
    }

    /** @param list<mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        return $this->guard(fn (): mixed => $this->db->value($this->sql($sql), $params));
    }

    /** @param list<mixed> $params */
    public function int(string $sql, array $params = []): int
    {
        return $this->guard(fn (): int => $this->db->int($this->sql($sql), $params));
    }

    /** @param list<mixed> $params */
    public function exec(string $sql, array $params = []): int
    {
        return $this->guard(fn (): int => $this->db->exec($this->sql($sql), $params));
    }

    /** @param array<string, mixed> $values */
    public function insert(string $table, array $values): int
    {
        $this->columns($values);

        return $this->guard(function () use ($table, $values): int {
            $cols = implode(', ', array_map(static fn (string $c): string => "`$c`", array_keys($values)));
            $this->db->exec('INSERT INTO ' . $this->table($table) . " ($cols) VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ')', array_values($values));

            return $this->db->int('SELECT LAST_INSERT_ID()');
        });
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $where
     */
    public function update(string $table, array $values, array $where): int
    {
        $this->columns($values + $where);
        if ($where === []) {
            throw new DatabaseError('update: "where" is empty and would change every row. Use exec() if that is what you want');
        }

        return $this->guard(fn (): int => $this->db->exec(
            'UPDATE ' . $this->table($table) . ' SET ' . implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($values))) . ' WHERE ' . implode(' AND ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($where))),
            [...array_values($values), ...array_values($where)],
        ));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public function transaction(\Closure $fn): mixed
    {
        return $this->db->tx($fn);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public function lock(string $name, \Closure $fn, int $waitSeconds = 5): mixed
    {
        try {
            return $this->db->lock('plugin:' . $this->plugin->slug . ':' . $name, min(15, max(0, $waitSeconds)), $fn);
        } catch (LockBusy) {
            throw new DatabaseError('lock "' . $name . '" is busy');
        }
    }

    private function sql(string $sql): string
    {
        if (preg_match('/(?<![A-Za-z0-9_])(' . preg_quote($this->db->prefix(), '/') . '[a-z_]+|(?:information_schema|performance_schema|mysql)`?\s*\.)/i', $sql, $m) === 1) {
            throw new DatabaseError('"' . $m[1] . '" is not a table of this plugin. Write your own tables as {name}, and use $site->content, $site->forms or $site->settings for the rest');
        }

        return (string) preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn (array $m): string => $this->table($m[1]), $sql);
    }

    private function table(string $name): string
    {
        if (!in_array($name, $this->plugin->tables(), true)) {
            throw new DatabaseError("table \"$name\" is not declared in plugin.json (\"tables\")");
        }

        return '`' . $this->plugin->table($name, $this->db->prefix()) . '`';
    }

    /** @param array<string, mixed> $values */
    private function columns(array $values): void
    {
        foreach (array_keys($values) as $c) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $c) !== 1) {
                throw new DatabaseError("\"$c\" is not a valid column name");
            }
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    private function guard(\Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (\Doctrine\DBAL\Exception\RetryableException $e) {
            // Impasse entre requisições: transaction() repete sozinha, desde que o erro original chegue até ela.
            throw $e;
        } catch (\Doctrine\DBAL\Exception $e) {
            throw new DatabaseError(self::clean($e->getMessage()), $e instanceof \Doctrine\DBAL\Exception\UniqueConstraintViolationException, $e);
        }
    }

    private static function clean(string $m): string
    {
        return (string) preg_replace('/^An exception occurred while executing a query: /', '', $m);
    }
}
