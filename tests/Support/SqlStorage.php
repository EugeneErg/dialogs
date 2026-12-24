<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ForgetInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

use function is_int;
use function is_string;

/**
 * SQLite, or PostgreSQL or MySQL when the environment has DIALOGS_DSN.
 */
final readonly class SqlStorage implements ForgetInterface, OutboxStorageInterface, StorageInterface
{
    private const string TIME = 'Y-m-d H:i:s.u';

    private const int DEADLOCK = 1213;

    /**
     * What may be sent now.
     */
    private const string TO_SEND = <<<'SQL'
        SELECT id FROM messages AS message
        WHERE finished_at IS NULL AND (hidden_until IS NULL OR hidden_until <= :now)
            AND (CAST(:channel AS CHAR) IS NULL OR (channel = :channel AND address = :address))
            AND NOT EXISTS (
                SELECT 1 FROM messages AS earlier
                WHERE earlier.finished_at IS NULL AND earlier.position < message.position
                    AND earlier.channel = message.channel AND earlier.address = message.address
            )
        ORDER BY created_at, position LIMIT 1
        SQL;

    private const string TO_EDIT = <<<'SQL'
        SELECT id FROM messages
        WHERE is_edit = 1 AND finished_at IS NOT NULL AND reason IS NULL
            AND (edit_until IS NULL OR edit_until <= :now)
            AND (CAST(:channel AS CHAR) IS NULL OR (channel = :channel AND address = :address))
        ORDER BY created_at, position LIMIT 1
        SQL;

    private function __construct(public PDO $pdo)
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
        $storage->createTables(<<<'SQL'
            DROP TABLE IF EXISTS events;
            DROP TABLE IF EXISTS dialogs;
            DROP TABLE IF EXISTS messages;
            DROP TABLE IF EXISTS sent;
            DROP TABLE IF EXISTS invitations;
            CREATE TABLE invitations (
                hash TEXT PRIMARY KEY, scenario TEXT NOT NULL, start TEXT NOT NULL, expires_at TEXT NOT NULL
            );
            CREATE TABLE events (
                channel TEXT NOT NULL, address TEXT NOT NULL, id TEXT NOT NULL, handled INTEGER NOT NULL,
                failures INTEGER NOT NULL, at TEXT NOT NULL, PRIMARY KEY (channel, address, id)
            );
            CREATE TABLE dialogs (
                id TEXT PRIMARY KEY, channel TEXT NOT NULL, address TEXT NOT NULL, person TEXT, scenario TEXT NOT NULL,
                number INTEGER NOT NULL, state TEXT, result TEXT, created_at TEXT NOT NULL, asked_at TEXT NOT NULL,
                position INTEGER NOT NULL, remind_at TEXT, reminders INTEGER NOT NULL, undelivered INTEGER NOT NULL,
                user_id TEXT, waiting TEXT, language TEXT
            );
            CREATE INDEX dialogs_to_remind ON dialogs (remind_at);
            CREATE INDEX dialogs_of_chat ON dialogs (channel, address, position);
            CREATE TABLE messages (
                id TEXT PRIMARY KEY, channel TEXT NOT NULL, address TEXT NOT NULL, dialog_id TEXT NOT NULL,
                number INTEGER NOT NULL, name TEXT NOT NULL, source TEXT NOT NULL, content TEXT NOT NULL,
                created_at TEXT NOT NULL, reply_to TEXT,
                position INTEGER NOT NULL, hidden_until TEXT, finished_at TEXT, reason TEXT, chosen TEXT,
                is_edit INTEGER NOT NULL DEFAULT 0, edit_until TEXT
            );
            CREATE INDEX messages_of_chat ON messages (channel, address, position);
            CREATE INDEX messages_of_dialog ON messages (dialog_id, number);
            CREATE TABLE sent (
                channel TEXT NOT NULL, address TEXT NOT NULL, id TEXT NOT NULL, message_id TEXT NOT NULL,
                part INTEGER NOT NULL, PRIMARY KEY (channel, address, id)
            );
            CREATE INDEX sent_of_message ON sent (message_id, part);
            SQL);

        return $storage;
    }

    public static function connect(string $file): self
    {
        $dsn = getenv('DIALOGS_DSN');
        $pdo = new PDO($dsn === false || $dsn === '' ? 'sqlite:' . $file : $dsn);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $storage = new self($pdo);

        match ($storage->driver()) {
            'mysql' => $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED'),
            'pgsql' => null,
            default => $pdo->exec('PRAGMA busy_timeout = 10000'),
        };

        return $storage;
    }

    public function atomically(Chat $chat, callable $work): mixed
    {
        if ($this->isMysql()) {
            return $this->atomicallyInMysql($chat, $work);
        }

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
        // MySQL counts 1 for an added row, 2 for a changed one, 0 for one that is as it was
        return $this->run(
            'INSERT INTO events VALUES (:channel, :address, :id, 1, 0, :now)' . ($this->isMysql()
                ? ' ON DUPLICATE KEY UPDATE handled = 1'
                : ' ON CONFLICT (channel, address, id) DO UPDATE SET handled = 1 WHERE events.handled = 0'),
            [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
        )->rowCount() > 0;
    }

    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int
    {
        if ($this->isMysql()) {
            $this->run(
                <<<'SQL'
                    INSERT INTO events VALUES (:channel, :address, :id, 0, LAST_INSERT_ID(1), :now)
                    ON DUPLICATE KEY UPDATE failures = LAST_INSERT_ID(failures + 1)
                    SQL,
                [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
            );

            return (int) $this->run('SELECT LAST_INSERT_ID()', [])->fetchColumn();
        }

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
                    (SELECT next FROM (SELECT COALESCE(MAX(position), 0) + 1 AS next FROM dialogs WHERE channel = :channel AND address = :address) AS last),
                    :remind, :reminders, :undelivered, :user, :waiting, :language
                )
                SQL . $this->orReplace([
                'number', 'state', 'result', 'asked_at', 'position', 'remind_at', 'reminders', 'undelivered', 'user_id',
                'waiting', 'language',
            ]),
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
                'remind' => $dialog->remindAt === null ? null : $this->time($dialog->remindAt),
                'reminders' => $dialog->reminders,
                'undelivered' => $dialog->undelivered,
                'user' => $dialog->user,
                'waiting' => $dialog->waiting,
                'language' => $dialog->language,
            ],
        );
    }

    public function findSilent(DateTimeImmutable $now, int $limit): array
    {
        return array_map(static fn (array $row): string => (string) $row['id'], $this->rows(
            'SELECT id FROM dialogs WHERE remind_at <= :now ORDER BY remind_at LIMIT :limit',
            ['now' => $this->time($now), 'limit' => $limit],
        ));
    }

    public function setReminder(string $dialogId, DateTimeImmutable|null $at): void
    {
        $this->run(
            'UPDATE dialogs SET remind_at = :at WHERE id = :id',
            ['id' => $dialogId, 'at' => $at === null ? null : $this->time($at)],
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
            (string) $row['source'],
            (string) $row['content'],
            $this->makeTime((string) $row['created_at']),
            $row['reply_to'] === null ? null : (string) $row['reply_to'],
            array_map(
                static fn (array $sent): string => (string) $sent['id'],
                $this->rows('SELECT id FROM sent WHERE message_id = :id ORDER BY part', ['id' => $id]),
            ),
            $row['finished_at'] === null ? null : $this->makeTime((string) $row['finished_at']),
        );
    }

    public function addMessage(MessageRecord $message): void
    {
        $this->run(
            <<<'SQL'
                INSERT INTO messages (id, channel, address, dialog_id, number, name, source, content, created_at, reply_to, position)
                VALUES (:id, :channel, :address, :dialog, :number, :name, :source, :content, :created, :reply,
                    (SELECT next FROM (SELECT COALESCE(MAX(position), 0) + 1 AS next FROM messages WHERE channel = :channel AND address = :address) AS last))
                SQL,
            [
                ...$this->chat($message->chat),
                'id' => $message->id,
                'dialog' => $message->dialogId,
                'number' => $message->number,
                'name' => $message->name,
                'source' => $message->source,
                'content' => $message->content,
                'created' => $this->time($message->createdAt),
                'reply' => $message->replyTo,
            ],
        );
    }

    public function findSent(Chat $chat, string $sentId): MessageRecord|null
    {
        $id = $this->run(
            'SELECT message_id FROM sent WHERE channel = :channel AND address = :address AND id = :id',
            [...$this->chat($chat), 'id' => $sentId],
        )->fetchColumn();

        return is_string($id) ? $this->findMessage($id) : null;
    }

    public function findQuestion(string $dialogId, int $number): array
    {
        return $this->messages($this->rows(
            'SELECT id FROM messages WHERE dialog_id = :dialog AND number = :number ORDER BY position',
            ['dialog' => $dialogId, 'number' => $number],
        ));
    }

    public function addEdit(string $messageId, string|null $chosen): void
    {
        $this->run(
            'UPDATE messages SET is_edit = 1, chosen = :chosen WHERE id = :id',
            ['id' => $messageId, 'chosen' => $chosen],
        );
    }

    public function addInvitation(InvitationRecord $invitation): void
    {
        $this->run('INSERT INTO invitations VALUES (:hash, :scenario, :start, :expires)', [
            'hash' => $invitation->hash,
            'scenario' => $invitation->scenario,
            'start' => $invitation->start,
            'expires' => $this->time($invitation->expiresAt),
        ]);
    }

    public function takeInvitation(string $hash, DateTimeImmutable $now): InvitationRecord|null
    {
        $parameters = ['hash' => $hash, 'now' => $this->time($now)];

        if ($this->isMysql()) {
            // whoever comes second waits here, and finds nothing
            $row = $this->rows(
                'SELECT * FROM invitations WHERE hash = :hash AND expires_at > :now FOR UPDATE',
                $parameters,
            )[0] ?? null;
            $this->run('DELETE FROM invitations WHERE hash = :hash AND expires_at > :now', $parameters);
        } else {
            $row = $this->rows(
                'DELETE FROM invitations WHERE hash = :hash AND expires_at > :now RETURNING *',
                $parameters,
            )[0] ?? null;
        }

        return $row === null ? null : new InvitationRecord(
            (string) $row['hash'],
            (string) $row['scenario'],
            (string) $row['start'],
            $this->makeTime((string) $row['expires_at']),
        );
    }

    public function forget(DateTimeImmutable $before): void
    {
        $this->forgetDialogs('state IS NULL AND asked_at < :before', ['before' => $this->time($before)]);
        $this->run('DELETE FROM events WHERE at < :before', ['before' => $this->time($before)]);
        $this->run('DELETE FROM invitations WHERE expires_at < :before', ['before' => $this->time($before)]);
    }

    public function forgetChat(Chat $chat): void
    {
        $this->forgetDialogs('channel = :channel AND address = :address', $this->chat($chat));
    }

    public function forgetPerson(string $channel, string $person): void
    {
        $this->forgetDialogs('channel = :channel AND person = :person', ['channel' => $channel, 'person' => $person]);
    }

    public function forgetUser(string $user): void
    {
        $this->forgetDialogs('user_id = :user', ['user' => $user]);
    }

    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): MessageRecord|null
    {
        if ($this->isMysql()) {
            $id = $this->leaseInMysql(self::TO_SEND, 'hidden_until', $this->leaseOf($now, $until, $chat));

            return $id === null ? null : $this->findMessage($id);
        }

        return $this->messages($this->rows(
            'UPDATE messages SET hidden_until = :until WHERE id = (' . self::TO_SEND . $this->skipLocked() . ') RETURNING id',
            $this->leaseOf($now, $until, $chat),
        ))[0] ?? null;
    }

    public function addSent(string $id, string $sentId, DateTimeImmutable $now): void
    {
        $this->run(
            <<<'SQL'
                INSERT INTO sent (channel, address, id, message_id, part)
                SELECT channel, address, :sent, id, (SELECT COUNT(*) FROM sent AS parts WHERE parts.message_id = :id)
                FROM messages WHERE id = :id
                SQL,
            ['id' => $id, 'sent' => $sentId],
        );
    }

    public function postpone(string $id, DateTimeImmutable $until): void
    {
        $this->run('UPDATE messages SET hidden_until = :until WHERE id = :id', ['id' => $id, 'until' => $this->time($until)]);
    }

    public function finish(string $id, Reason|null $reason, DateTimeImmutable $now): void
    {
        $this->run(
            'UPDATE messages SET finished_at = :now, reason = :reason WHERE id = :id',
            ['id' => $id, 'now' => $this->time($now), 'reason' => $reason?->value],
        );
    }

    public function leaseEdit(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): EditRecord|null
    {
        if ($this->isMysql()) {
            $id = $this->leaseInMysql(self::TO_EDIT, 'edit_until', $this->leaseOf($now, $until, $chat));
        } else {
            $id = $this->rows(
                'UPDATE messages SET edit_until = :until WHERE id = (' . self::TO_EDIT . $this->skipLocked() . ') RETURNING id',
                $this->leaseOf($now, $until, $chat),
            )[0]['id'] ?? null;
        }

        if ($id === null) {
            return null;
        }

        $message = $this->findMessage((string) $id);
        $chosen = $this->run('SELECT chosen FROM messages WHERE id = :id', ['id' => $id])->fetchColumn();

        return $message === null ? null : new EditRecord($message, is_string($chosen) ? $chosen : null);
    }

    public function postponeEdit(string $id, DateTimeImmutable $until): void
    {
        $this->run('UPDATE messages SET edit_until = :until WHERE id = :id', ['id' => $id, 'until' => $this->time($until)]);
    }

    public function finishEdit(string $id, DateTimeImmutable $now): void
    {
        $this->run('UPDATE messages SET is_edit = 0 WHERE id = :id', ['id' => $id]);
    }

    /**
     * For tests: the last thing said in the chat.
     */
    public function lastMessage(Chat $chat): MessageRecord|null
    {
        $row = $this->rows(
            'SELECT id FROM messages WHERE channel = :channel AND address = :address ORDER BY position DESC LIMIT 1',
            $this->chat($chat),
        )[0] ?? null;

        return $row === null ? null : $this->findMessage((string) $row['id']);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function forgetDialogs(string $where, array $parameters): void
    {
        foreach ($this->rows('SELECT id, channel, address FROM dialogs WHERE ' . $where, $parameters) as $row) {
            $this->atomically(new Chat((string) $row['channel'], (string) $row['address']), function () use ($row): void {
                $id = ['id' => $row['id']];
                $this->run('DELETE FROM sent WHERE message_id IN (SELECT id FROM messages WHERE dialog_id = :id)', $id);
                $this->run('DELETE FROM messages WHERE dialog_id = :id', $id);
                $this->run('DELETE FROM dialogs WHERE id = :id', $id);
            });
        }
    }

    /**
     * The lock is taken before the transaction begins and is given back after it ends: whoever waited for it sees all that
     * was done.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function atomicallyInMysql(Chat $chat, callable $work): mixed
    {
        // a name has no more than 64 characters
        $lock = ['lock' => 'dialogs:' . md5($chat->channel . '|' . $chat->address)];

        if ((int) $this->run('SELECT GET_LOCK(:lock, 10)', $lock)->fetchColumn() !== 1) {
            throw new RuntimeException('The chat is busy.');
        }

        try {
            for ($try = 1;; ++$try) {
                $this->pdo->exec('START TRANSACTION');

                try {
                    $result = $work();
                    $this->pdo->exec('COMMIT');

                    return $result;
                } catch (Throwable $exception) {
                    $this->pdo->exec('ROLLBACK');

                    if ($try === 5 || !$this->isDeadlock($exception)) {
                        throw $exception;
                    }
                }
            }
        } finally {
            $this->run('SELECT RELEASE_LOCK(:lock)', $lock)->fetchColumn();
        }
    }

    private function isDeadlock(Throwable|null $exception): bool
    {
        return $exception !== null && (
            ($exception instanceof PDOException && ($exception->errorInfo[1] ?? null) === self::DEADLOCK)
            || $this->isDeadlock($exception->getPrevious())
        );
    }

    /**
     * There is no RETURNING, and FOR UPDATE SKIP LOCKED locks every row it had to sort, not only the first: others would
     * find nothing. So a message is taken by whoever changes it first, and the rest look again.
     *
     * @param array<string, string|null> $parameters
     */
    private function leaseInMysql(string $search, string $until, array $parameters): string|null
    {
        while (true) {
            $id = $this->run($search, array_diff_key($parameters, ['until' => 0]))->fetchColumn();

            if (!is_string($id)) {
                return null;
            }

            $isTaken = $this->run(
                "UPDATE messages SET {$until} = :until WHERE id = :id AND ({$until} IS NULL OR {$until} <= :now)",
                ['id' => $id, 'now' => $parameters['now'], 'until' => $parameters['until']],
            )->rowCount() === 1;

            if ($isTaken) {
                return $id;
            }
        }
    }

    /**
     * MySQL needs a length for a key, and by default takes "a" for "A".
     */
    private function createTables(string $sql): void
    {
        if ($this->isMysql()) {
            $sql = str_replace(['TEXT', ');'], ['VARCHAR(191)', ') COLLATE utf8mb4_0900_bin;'], $sql);
            $sql = (string) preg_replace('/\\b(start|state|result|waiting|content|chosen|source) VARCHAR\\(191\\)/', '$1 LONGTEXT', $sql);
            $sql = (string) preg_replace('/(CREATE INDEX [^;]+\\)) COLLATE utf8mb4_0900_bin;/', '$1;', $sql);
        }

        // one by one: of many at once PDO reports only the first error
        foreach (array_filter(array_map(trim(...), explode(';', $sql))) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    /**
     * @param list<string> $columns
     */
    private function orReplace(array $columns): string
    {
        return $this->isMysql()
            ? ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $name): string => "{$name} = VALUES({$name})", $columns))
            : ' ON CONFLICT (id) DO UPDATE SET ' . implode(', ', array_map(static fn (string $name): string => "{$name} = excluded.{$name}", $columns));
    }

    /**
     * Two senders at once take two messages.
     */
    private function skipLocked(): string
    {
        return $this->isPostgres() ? ' FOR UPDATE SKIP LOCKED' : '';
    }

    /**
     * @return array<string, string|null>
     */
    private function leaseOf(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): array
    {
        return [
            'now' => $this->time($now),
            'until' => $this->time($until),
            'channel' => $chat?->channel,
            'address' => $chat?->address,
        ];
    }

    /**
     * @param list<array<string, int|string|null>> $rows
     *
     * @return list<MessageRecord>
     */
    private function messages(array $rows): array
    {
        return array_values(array_filter(
            array_map(fn (array $row): MessageRecord|null => $this->findMessage((string) $row['id']), $rows),
        ));
    }

    private function isPostgres(): bool
    {
        return $this->driver() === 'pgsql';
    }

    private function isMysql(): bool
    {
        return $this->driver() === 'mysql';
    }

    private function driver(): mixed
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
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
            $row['remind_at'] === null ? null : $this->makeTime((string) $row['remind_at']),
            (int) $row['reminders'],
            (int) $row['undelivered'],
            $row['user_id'] === null ? null : (string) $row['user_id'],
            $row['waiting'] === null ? null : (string) $row['waiting'],
            $row['language'] === null ? null : (string) $row['language'],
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
