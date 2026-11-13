<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Database;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Accesso al DB con query parametrizzate. La connessione si apre alla prima query:
 * le richieste che non toccano il DB (asset, health senza DB) non la aprono.
 *
 * @phpstan-type Row array<string, mixed>
 */
final class Database
{
    public const TRANSACTION_ATTEMPTS = 3;

    private ?PDO $pdo = null;
    private int $queries = 0;

    public function __construct(private readonly ConnectionFactory $connections) {}

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connections->create();
    }

    /**
     * @param array<string|int, mixed> $params
     * @return Row|null
     */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return \is_array($row) ? $row : null;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return list<Row>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        /** @var list<Row> */
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * @param array<string|int, mixed> $params
     */
    public function fetchValue(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<string|int, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * @param array<string, mixed> $values colonna => valore
     */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $sql = \sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', array_map(static fn(string $c): string => "`{$c}`", $columns)),
            implode(', ', array_map(static fn(string $c): string => ':' . $c, $columns)),
        );
        $this->run($sql, $values);

        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $values colonna => valore
     */
    public function update(string $table, int $id, array $values): int
    {
        if ($values === []) {
            return 0;
        }
        $set = implode(', ', array_map(static fn(string $c): string => "`{$c}` = :{$c}", array_keys($values)));

        return $this->execute("UPDATE `{$table}` SET {$set} WHERE id = :__id", $values + ['__id' => $id]);
    }

    /** Query eseguite da questa istanza (per i test sul numero di query, §9.2). */
    public function queryCount(): int
    {
        return $this->queries;
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $callback();
        }
        // Deadlock (1213) e timeout dei lock (1205) fra richieste concorrenti: MySQL annulla la
        // transazione e va ripetuta. Le callback toccano solo il DB, quindi ripeterle è sicuro.
        for ($attempt = 1; ; ++$attempt) {
            $pdo->beginTransaction();
            try {
                $result = $callback();
                $pdo->commit();

                return $result;
            } catch (Throwable $e) {
                $pdo->rollBack();
                $code = $e instanceof PDOException ? ($e->errorInfo[1] ?? null) : null;
                if (!\in_array($code, [1213, 1205], true) || $attempt >= self::TRANSACTION_ATTEMPTS) {
                    throw $e;
                }
                usleep(random_int(20_000, 80_000) * $attempt);
            }
        }
    }

    /**
     * @param array<string|int, mixed> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        ++$this->queries;
        $statement = $this->pdo()->prepare($sql);
        foreach ($params as $key => $value) {
            [$value, $type] = match (true) {
                \is_bool($value) => [(int) $value, PDO::PARAM_INT],
                \is_int($value) => [$value, PDO::PARAM_INT],
                $value === null => [null, PDO::PARAM_NULL],
                default => [$value, PDO::PARAM_STR],
            };
            $statement->bindValue(\is_int($key) ? $key + 1 : ':' . $key, $value, $type);
        }
        $statement->execute();

        return $statement;
    }
}
