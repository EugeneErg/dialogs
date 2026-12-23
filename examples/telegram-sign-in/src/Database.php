<?php

declare(strict_types=1);

namespace Example;

use PDO;
use PDOStatement;
use Throwable;

use function is_int;

/**
 * SQLite with one writer at a time: stricter than the lock of a chat that dialogs need.
 */
final class Database
{
    private bool $inTransaction = false;

    private readonly PDO $pdo;

    public function __construct(string $file)
    {
        $this->pdo = new PDO('sqlite:' . $file);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS inbound_requests (
                code_hash TEXT PRIMARY KEY, browser_token_hash TEXT NOT NULL UNIQUE, type TEXT NOT NULL,
                action TEXT NOT NULL, started_by TEXT, origin TEXT, created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL, approved_by TEXT
            );
            CREATE TABLE IF NOT EXISTS identities (
                type TEXT NOT NULL, address TEXT NOT NULL, user_id TEXT NOT NULL, created_at INTEGER NOT NULL,
                PRIMARY KEY (type, address)
            );
            CREATE TABLE IF NOT EXISTS messages (
                channel TEXT NOT NULL, address TEXT NOT NULL, id TEXT NOT NULL, received_at INTEGER NOT NULL,
                PRIMARY KEY (channel, address, id)
            );
            CREATE TABLE IF NOT EXISTS dialogs (
                position INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
                address TEXT NOT NULL, scenario TEXT NOT NULL, context TEXT NOT NULL, status TEXT NOT NULL,
                question TEXT, result TEXT, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS outgoing (
                position INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
                address TEXT NOT NULL, dialog_id TEXT NOT NULL, scenario TEXT NOT NULL, step TEXT NOT NULL,
                data TEXT NOT NULL, reply_to TEXT, created_at INTEGER NOT NULL, leased_until INTEGER,
                external_id TEXT, done_at INTEGER
            );
            SQL);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        if ($this->inTransaction) {
            return $work();
        }

        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->inTransaction = true;

        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $exception) {
            $this->pdo->exec('ROLLBACK');

            throw $exception;
        } finally {
            $this->inTransaction = false;
        }
    }

    /**
     * @param array<string, int|string|null> $parameters
     *
     * @return int how many rows were changed
     */
    public function execute(string $sql, array $parameters): int
    {
        return $this->run($sql, $parameters)->rowCount();
    }

    /**
     * @param array<string, int|string|null> $parameters
     */
    public function row(string $sql, array $parameters): Row|null
    {
        return $this->rows($sql, $parameters)[0] ?? null;
    }

    /**
     * @param array<string, int|string|null> $parameters
     *
     * @return list<Row>
     */
    public function rows(string $sql, array $parameters): array
    {
        /** @var list<array<string, int|string|null>> $rows */
        $rows = $this->run($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $row): Row => new Row($row), $rows);
    }

    /**
     * @param array<string, int|string|null> $parameters
     */
    private function run(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }

        $statement->execute();

        return $statement;
    }
}
