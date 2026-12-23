<?php

declare(strict_types=1);

namespace AgentPress\Database;

use AgentPress\Kernel\Config;
use AgentPress\Log\Redactor;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Result;

/**
 * Acesso ao banco. O SQL cita as tabelas entre chaves ({entries}) e o prefixo da instalação
 * é aplicado aqui. Valores vão sempre por parâmetro.
 */
final class Db
{
    private ?Connection $conn = null;

    /** @var list<\Closure(): void> */
    private array $afterCommit = [];

    public function __construct(private readonly Config $config)
    {
        Redactor::register($config->database()['password']);
    }

    /** @param array{host: string, port: int, name: string, user: string, password: string, socket: string} $c */
    public static function connect(array $c, int $timeout = 5): Connection
    {
        $params = [
            'driver' => 'pdo_mysql', 'user' => $c['user'], 'password' => $c['password'], 'dbname' => $c['name'], 'charset' => 'utf8mb4',
            'driverOptions' => [\PDO::ATTR_TIMEOUT => $timeout, \PDO::ATTR_EMULATE_PREPARES => false],
        ];
        if ($c['socket'] !== '') {
            $params['unix_socket'] = $c['socket'];
        } else {
            $params += ['host' => $c['host'], 'port' => $c['port']];
        }
        $conn = DriverManager::getConnection($params);
        $conn->executeStatement("SET time_zone = '+00:00', sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO', innodb_lock_wait_timeout = 15");

        return $conn;
    }

    public function conn(): Connection
    {
        return $this->conn ??= self::connect($this->config->database());
    }

    public function prefix(): string
    {
        return $this->config->prefix();
    }

    public function sql(string $sql): string
    {
        return (string) preg_replace('/\{([a-z_]+)\}/', $this->config->prefix() . '$1', $sql);
    }

    /** @param list<mixed>|array<string, mixed> $params */
    public function query(string $sql, array $params = []): Result
    {
        [$p, $t] = self::bind($params);

        return $this->conn()->executeQuery($this->sql($sql), $p, $t);
    }

    /** @param list<mixed>|array<string, mixed> $params */
    public function exec(string $sql, array $params = []): int
    {
        [$p, $t] = self::bind($params);

        return (int) $this->conn()->executeStatement($this->sql($sql), $p, $t);
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return array<string, mixed>|null
     */
    public function row(string $sql, array $params = []): ?array
    {
        $r = $this->query($sql, $params)->fetchAssociative();

        return $r === false ? null : $r;
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAllAssociative();
    }

    /** @param list<mixed>|array<string, mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->query($sql, $params)->fetchOne();

        return $v === false ? null : $v;
    }

    /** @param list<mixed>|array<string, mixed> $params */
    public function int(string $sql, array $params = []): int
    {
        return Data::toInt($this->value($sql, $params));
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return list<mixed>
     */
    public function column(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchFirstColumn();
    }

    /** @param array<string, mixed> $values */
    public function insert(string $table, array $values): int
    {
        $cols = implode(', ', array_map(static fn (string $c): string => "`$c`", array_keys($values)));
        $this->exec("INSERT INTO {{$table}} ($cols) VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ')', array_values($values));

        // Direto no PDO: o Doctrine lança erro quando a tabela não tem numeração automática.
        $pdo = $this->conn()->getNativeConnection();

        return $pdo instanceof \PDO ? (int) $pdo->lastInsertId() : 0;
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $where
     */
    public function update(string $table, array $values, array $where): int
    {
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($values)));
        $cond = implode(' AND ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($where)));

        return $this->exec("UPDATE {{$table}} SET $set WHERE $cond", [...array_values($values), ...array_values($where)]);
    }

    /**
     * Transação. Só a mais externa repete em caso de impasse (deadlock) entre requisições.
     *
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public function tx(\Closure $fn): mixed
    {
        $c = $this->conn();
        if ($c->isTransactionActive()) {
            return $fn();
        }
        for ($try = 1;; ++$try) {
            $this->afterCommit = [];
            $c->beginTransaction();
            try {
                $r = $fn();
                $c->commit();
            } catch (\Throwable $e) {
                $this->afterCommit = [];
                try {
                    $c->rollBack();
                } catch (\Throwable) {
                    // A conexão caiu ou o banco já desfez sozinho.
                }
                if ($try < 4 && ($e instanceof DeadlockException || $e instanceof LockWaitTimeoutException)) {
                    usleep(random_int(5_000, 40_000) * $try);
                    continue;
                }
                throw $e;
            }
            $run = $this->afterCommit;
            $this->afterCommit = [];
            foreach ($run as $cb) {
                $cb();
            }

            return $r;
        }
    }

    /** Executa depois que a transação externa confirmar; na hora, se não houver transação. */
    public function afterCommit(\Closure $fn): void
    {
        if ($this->conn()->isTransactionActive()) {
            $this->afterCommit[] = $fn;
        } else {
            $fn();
        }
    }

    /**
     * Trava nomeada do banco: serve para requisições simultâneas em processos diferentes.
     *
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    public function lock(string $name, int $seconds, \Closure $fn): mixed
    {
        $key = substr(hash('sha256', $this->config->database()['name'] . '|' . $this->prefix() . '|' . $name), 0, 60);
        if (Data::toInt($this->value('SELECT GET_LOCK(?, ?)', [$key, $seconds])) !== 1) {
            throw new LockBusy($name);
        }
        try {
            return $fn();
        } finally {
            $this->value('SELECT RELEASE_LOCK(?)', [$key]);
        }
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return array{list<mixed>|array<string, mixed>, array<int<0, max>|string, ParameterType>}
     */
    private static function bind(array $params): array
    {
        $types = [];
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $params[$k] = Json::encode($v);
                $v = '';
            } elseif (is_bool($v)) {
                $params[$k] = (int) $v;
                $v = 1;
            }
            $types[$k] = is_int($v) ? ParameterType::INTEGER : ($v === null ? ParameterType::NULL : ParameterType::STRING);
        }

        return [$params, $types];
    }
}
