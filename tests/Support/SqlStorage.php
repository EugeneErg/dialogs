<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use PDO;
use PDOStatement;
use Throwable;

use function is_int;

/**
 * SQLite, or PostgreSQL when the environment has DIALOGS_DSN.
 */
final readonly class SqlStorage implements StorageInterface
{
    private const string TIME = 'Y-m-d H:i:s.u';

    private function __construct(private PDO $pdo)
    {
    }

    /**
     * With empty tables.
     *
     * @param string $file for SQLite
     */
    public static function create(string $file): self
    {
        $storage = self::connect($file);
        $storage->pdo->exec(<<<'SQL'
            DROP TABLE IF EXISTS events;
            DROP TABLE IF EXISTS dialogs;
            DROP TABLE IF EXISTS messages;
            CREATE TABLE events (
                channel TEXT NOT NULL, address TEXT NOT NULL, id TEXT NOT NULL, handled INTEGER NOT NULL,
                failures INTEGER NOT NULL, at TEXT NOT NULL, PRIMARY KEY (channel, address, id)
            );
            CREATE TABLE dialogs (
                id TEXT PRIMARY KEY, channel TEXT NOT NULL, address TEXT NOT NULL, person TEXT, scenario TEXT NOT NULL,
                number INTEGER NOT NULL, state TEXT, result TEXT, created_at TEXT NOT NULL, asked_at TEXT NOT NULL,
                position INTEGER NOT NULL
            );
            CREATE INDEX dialogs_of_chat ON dialogs (channel, address, position);
            CREATE TABLE messages (
                id TEXT PRIMARY KEY, channel TEXT NOT NULL, address TEXT NOT NULL, dialog_id TEXT NOT NULL,
                number INTEGER NOT NULL, name TEXT NOT NULL, content TEXT NOT NULL, created_at TEXT NOT NULL
            );
            SQL);

        return $storage;
    }

    public static function connect(string $file): self
    {
        $dsn = getenv('DIALOGS_DSN');
        $pdo = new PDO($dsn === false || $dsn === '' ? 'sqlite:' . $file : $dsn);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $storage = new self($pdo);

        if (!$storage->isPostgres()) {
            $pdo->exec('PRAGMA busy_timeout = 10000');
        }

        return $storage;
    }

    public function atomically(Chat $chat, callable $work): mixed
    {
        // SQLite has one writer at a time: stricter than a lock of a chat
        $this->pdo->exec($this->isPostgres() ? 'BEGIN' : 'BEGIN IMMEDIATE');

        try {
            if ($this->isPostgres()) {
                $this->run(
                    'SELECT pg_advisory_xact_lock(hashtextextended(:chat, 0))',
                    ['chat' => $chat->channel . '|' . $chat->address],
                );
            }

            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (Throwable $exception) {
            $this->pdo->exec('ROLLBACK');

            throw $exception;
        }
    }

    public function remember(Chat $chat, string $eventId, DateTimeImmutable $now): bool
    {
        return $this->run(
            <<<'SQL'
                INSERT INTO events VALUES (:channel, :address, :id, 1, 0, :now)
                ON CONFLICT (channel, address, id) DO UPDATE SET handled = 1 WHERE events.handled = 0
                SQL,
            [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
        )->rowCount() === 1;
    }

    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int
    {
        return (int) $this->run(
            <<<'SQL'
                INSERT INTO events VALUES (:channel, :address, :id, 0, 1, :now)
                ON CONFLICT (channel, address, id) DO UPDATE SET failures = events.failures + 1 RETURNING failures
                SQL,
            [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
        )->fetchColumn();
    }

    public function findDialog(string $id): DialogRecord|null
    {
        return $this->dialogs('SELECT * FROM dialogs WHERE id = :id', ['id' => $id])[0] ?? null;
    }

    public function findActive(Chat $chat): array
    {
        return $this->dialogs(
            <<<'SQL'
                SELECT * FROM dialogs WHERE channel = :channel AND address = :address AND state IS NOT NULL
                ORDER BY position DESC
                SQL,
            $this->chat($chat),
        );
    }

    public function saveDialog(DialogRecord $dialog): void
    {
        // the chat is locked: nobody takes the same position
        $this->run(
            <<<'SQL'
                INSERT INTO dialogs VALUES (
                    :id, :channel, :address, :person, :scenario, :number, :state, :result, :created, :asked,
                    (SELECT COALESCE(MAX(position), 0) + 1 FROM dialogs WHERE channel = :channel AND address = :address)
                )
                ON CONFLICT (id) DO UPDATE SET number = excluded.number, state = excluded.state, result = excluded.result,
                    asked_at = excluded.asked_at, position = excluded.position
                SQL,
            [
                ...$this->chat($dialog->chat),
                'id' => $dialog->id,
                'person' => $dialog->person,
                'scenario' => $dialog->scenario,
                'number' => $dialog->number,
                'state' => $dialog->state,
                'result' => $dialog->result,
                'created' => $this->time($dialog->createdAt),
                'asked' => $this->time($dialog->askedAt),
            ],
        );
    }

    public function findMessage(string $id): MessageRecord|null
    {
        $row = $this->rows('SELECT * FROM messages WHERE id = :id', ['id' => $id])[0] ?? null;

        return $row === null ? null : new MessageRecord(
            (string) $row['id'],
            new Chat((string) $row['channel'], (string) $row['address']),
            (string) $row['dialog_id'],
            (int) $row['number'],
            (string) $row['name'],
            (string) $row['content'],
            $this->makeTime((string) $row['created_at']),
        );
    }

    public function addMessage(MessageRecord $message): void
    {
        $this->run(
            'INSERT INTO messages VALUES (:id, :channel, :address, :dialog, :number, :name, :content, :created)',
            [
                ...$this->chat($message->chat),
                'id' => $message->id,
                'dialog' => $message->dialogId,
                'number' => $message->number,
                'name' => $message->name,
                'content' => $message->content,
                'created' => $this->time($message->createdAt),
            ],
        );
    }

    /**
     * For tests: the last thing said in the chat.
     */
    public function lastMessage(Chat $chat): MessageRecord|null
    {
        $order = $this->isPostgres() ? 'ctid' : 'rowid';
        $row = $this->rows(
            'SELECT id FROM messages WHERE channel = :channel AND address = :address ORDER BY ' . $order . ' DESC LIMIT 1',
            $this->chat($chat),
        )[0] ?? null;

        return $row === null ? null : $this->findMessage((string) $row['id']);
    }

    private function isPostgres(): bool
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    }

    /**
     * @return array{channel: string, address: string}
     */
    private function chat(Chat $chat): array
    {
        return ['channel' => $chat->channel, 'address' => $chat->address];
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::TIME);
    }

    private function makeTime(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    /**
     * @param array<string, int|string|null> $parameters
     *
     * @return list<DialogRecord>
     */
    private function dialogs(string $sql, array $parameters): array
    {
        return array_map(fn (array $row): DialogRecord => new DialogRecord(
            (string) $row['id'],
            new Chat((string) $row['channel'], (string) $row['address']),
            $row['person'] === null ? null : (string) $row['person'],
            (string) $row['scenario'],
            (int) $row['number'],
            $row['state'] === null ? null : (string) $row['state'],
            $row['result'] === null ? null : (string) $row['result'],
            $this->makeTime((string) $row['created_at']),
            $this->makeTime((string) $row['asked_at']),
        ), $this->rows($sql, $parameters));
    }

    /**
     * @param array<string, int|string|null> $parameters
     *
     * @return list<array<string, int|string|null>>
     */
    private function rows(string $sql, array $parameters): array
    {
        /** @var list<array<string, int|string|null>> */
        return $this->run($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, int|string|null> $parameters
     */
    private function run(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }

        $statement->execute();

        return $statement;
    }
}
