<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DropTable;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Preparer\Enum\LockMode;
use EugeneErg\Preparer\Enum\LockWait;
use EugeneErg\Preparer\Query\Statement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Schema\Index;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\Preparer\Source\Table;
use EugeneErg\Preparer\Sql;
use EugeneErg\PreparerPdo\Connection;
use PDO;

use function count;

/**
 * PostgreSQL and MySQL by one code: eugeneerg/preparer knows how they differ. Copy it, without the part for tests.
 */
final readonly class DatabaseStorage implements TestStorageInterface
{
    /**
     * The usual one of PostgreSQL. That of MySQL locks more: whoever looks for a message holds those who add others.
     */
    private const IsolationLevel ISOLATION = IsolationLevel::ReadCommitted;

    private const int ATTEMPTS = 5;

    private Table $chats;

    private Table $events;

    private Table $dialogs;

    private Table $messages;

    private Table $sent;

    private Table $invitations;

    public function __construct(private Connection $database, private PDO $pdo)
    {
        $this->chats = new Table('chats', columns: [
            'channel' => Column::varchar(64)->primaryKey(),
            'address' => Column::varchar(191)->primaryKey(),
        ]);
        $this->events = new Table('events', columns: [
            'channel' => Column::varchar(64)->primaryKey(),
            'address' => Column::varchar(191)->primaryKey(),
            'id' => Column::varchar(191)->primaryKey(),
            'handled' => Column::boolean(),
            'failures' => Column::integer(),
            'at' => Column::timestamp(),
        ]);
        $this->dialogs = new Table('dialogs', columns: [
            'id' => Column::varchar(64)->primaryKey(),
            'channel' => Column::varchar(64),
            'address' => Column::varchar(191),
            'person' => Column::varchar(191)->nullable(),
            'scenario' => Column::varchar(191),
            'number' => Column::integer(),
            'state' => Column::text()->nullable(),
            'result' => Column::text()->nullable(),
            'created_at' => Column::timestamp(),
            'asked_at' => Column::timestamp(),
            'position' => Column::integer(),
            'remind_at' => Column::timestamp()->nullable(),
            'reminders' => Column::integer(),
            'undelivered' => Column::integer(),
            'user_id' => Column::varchar(191)->nullable(),
            'waiting' => Column::text()->nullable(),
            'language' => Column::varchar(64)->nullable(),
        ], indexes: [
            'to_remind' => Index::on('remind_at'),
            'of_chat' => Index::on('channel', 'address', 'position'),
        ]);
        $this->messages = new Table('messages', columns: [
            'id' => Column::varchar(64)->primaryKey(),
            'channel' => Column::varchar(64),
            'address' => Column::varchar(191),
            'dialog_id' => Column::varchar(64),
            'number' => Column::integer(),
            'name' => Column::varchar(191),
            'source' => Column::text(),
            'content' => Column::text(),
            'created_at' => Column::timestamp(),
            'reply_to' => Column::varchar(191)->nullable(),
            'position' => Column::integer(),
            'hidden_until' => Column::timestamp()->nullable(),
            'finished_at' => Column::timestamp()->nullable(),
            'reason' => Column::varchar(64)->nullable(),
            'chosen' => Column::text()->nullable(),
            'is_edit' => Column::boolean()->default(false),
            'edit_until' => Column::timestamp()->nullable(),
        ], indexes: [
            'of_chat' => Index::on('channel', 'address', 'position'),
            'of_dialog' => Index::on('dialog_id', 'number'),
        ]);
        $this->sent = new Table('sent', columns: [
            'channel' => Column::varchar(64)->primaryKey(),
            'address' => Column::varchar(191)->primaryKey(),
            'id' => Column::varchar(191)->primaryKey(),
            'message_id' => Column::varchar(64),
            'part' => Column::integer(),
        ], indexes: ['of_message' => Index::on('message_id', 'part')]);
        $this->invitations = new Table('invitations', columns: [
            'hash' => Column::varchar(64)->primaryKey(),
            'scenario' => Column::varchar(191),
            'start' => Column::text(),
            'expires_at' => Column::timestamp(),
        ]);
    }

    public function createTables(): void
    {
        foreach ([$this->chats, $this->events, $this->dialogs, $this->messages, $this->sent, $this->invitations] as $table) {
            $this->database->execute(new DropTable([$table], ifExists: true));
            $this->database->execute(new CreateTable($table));
        }
    }

    public function atomically(Chat $chat, callable $work): mixed
    {
        return $this->database->transaction(function () use ($chat, $work): mixed {
            $this->database->execute(
                (new Rows())->insert($this->chats, $this->chat($chat))->onConflictDoNothing('channel', 'address'),
            );
            // the lock of the chat
            $this->database->fetchAll(Sql::select(
                "SELECT channel FROM {$this->chats} WHERE channel = :channel AND address = :address FOR UPDATE",
                $this->chat($chat),
            ));

            return $work();
        }, self::ISOLATION, attempts: self::ATTEMPTS);
    }

    public function remember(Chat $chat, string $eventId, DateTimeImmutable $now): bool
    {
        // the chat is locked: nobody comes between
        $event = [...$this->chat($chat), 'id' => $eventId];
        $isHandled = $this->database->fetchValue(Sql::select(
            "SELECT handled FROM {$this->events} WHERE channel = :channel AND address = :address AND id = :id",
            $event,
        ));

        if ($isHandled === true) {
            return false;
        }

        $this->database->execute(
            (new Rows())
                ->insert($this->events, [...$event, 'handled' => true, 'failures' => 0, 'at' => $now])
                ->onConflictUpdate(['channel', 'address', 'id'], ['handled' => true]),
        );

        return true;
    }

    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int
    {
        $failures = $this->events->getInteger('failures');
        $count = (new Rows())
            ->insert($this->events, [
                ...$this->chat($chat), 'id' => $eventId, 'handled' => false, 'failures' => 1, 'at' => $now,
            ])
            ->onConflictUpdate(['channel', 'address', 'id'], ['failures' => $failures->plus(1)]);

        /** @var int */
        return $this->database->fetchValue($count->select(['failures' => $failures]));
    }

    public function findDialog(string $id): DialogRecord|null
    {
        return $this->dialogs(Sql::select("SELECT * FROM {$this->dialogs} WHERE id = :id", ['id' => $id]))[0] ?? null;
    }

    public function findActive(Chat $chat): array
    {
        return $this->dialogs(Sql::select(
            <<<SQL
                SELECT * FROM {$this->dialogs}
                WHERE channel = :channel AND address = :address AND state IS NOT NULL
                ORDER BY position DESC
                SQL,
            $this->chat($chat),
        ));
    }

    public function saveDialog(DialogRecord $dialog): void
    {
        $changing = [
            'number' => $dialog->number,
            'state' => $dialog->state,
            'result' => $dialog->result,
            'asked_at' => $dialog->askedAt,
            'position' => $this->nextPosition($this->dialogs, $dialog->chat),
            'remind_at' => $dialog->remindAt,
            'reminders' => $dialog->reminders,
            'undelivered' => $dialog->undelivered,
            'user_id' => $dialog->user,
            'waiting' => $dialog->waiting,
            'language' => $dialog->language,
        ];
        $this->database->execute((new Rows())->insert($this->dialogs, [
            ...$this->chat($dialog->chat),
            'id' => $dialog->id,
            'person' => $dialog->person,
            'scenario' => $dialog->scenario,
            'created_at' => $dialog->createdAt,
            ...$changing,
        ])->onConflictUpdate(['id'], $changing));
    }

    public function findSilent(DateTimeImmutable $now, int $limit): array
    {
        $at = $this->dialogs->getDateTime('remind_at');

        return $this->ids(
            (new Rows(limit: $limit))
                ->from($this->dialogs)
                ->where($at->lessOrEquals($now))
                ->orderBy($at)
                ->select(['id' => $this->dialogs->getString('id')]),
        );
    }

    public function setReminder(string $dialogId, DateTimeImmutable|null $at): void
    {
        $this->change($this->dialogs, $dialogId, ['remind_at' => $at]);
    }

    public function findMessage(string $id): MessageRecord|null
    {
        /**
         * @var array{id: string, channel: string, address: string, dialog_id: string, number: int, name: string,
         *     source: string, content: string, created_at: DateTimeImmutable, reply_to: string|null,
         *     finished_at: DateTimeImmutable|null}|null $row
         */
        $row = $this->database->fetchOne(Sql::select("SELECT * FROM {$this->messages} WHERE id = :id", ['id' => $id]));

        return $row === null ? null : new MessageRecord(
            $row['id'],
            new Chat($row['channel'], $row['address']),
            $row['dialog_id'],
            $row['number'],
            $row['name'],
            $row['source'],
            $row['content'],
            $row['created_at'],
            $row['reply_to'],
            $this->ids(Sql::select("SELECT id FROM {$this->sent} WHERE message_id = :id ORDER BY part", ['id' => $id])),
            $row['finished_at'],
        );
    }

    public function addMessage(MessageRecord $message): void
    {
        $this->database->execute((new Rows())->insert($this->messages, [
            ...$this->chat($message->chat),
            'id' => $message->id,
            'dialog_id' => $message->dialogId,
            'number' => $message->number,
            'name' => $message->name,
            'source' => $message->source,
            'content' => $message->content,
            'created_at' => $message->createdAt,
            'reply_to' => $message->replyTo,
            'position' => $this->nextPosition($this->messages, $message->chat),
        ]));
    }

    public function findSent(Chat $chat, string $sentId): MessageRecord|null
    {
        /** @var string|null $id */
        $id = $this->database->fetchValue(Sql::select(
            "SELECT message_id FROM {$this->sent} WHERE channel = :channel AND address = :address AND id = :id",
            [...$this->chat($chat), 'id' => $sentId],
        ));

        return $id === null ? null : $this->findMessage($id);
    }

    public function findQuestion(string $dialogId, int $number): array
    {
        return array_values(array_filter(array_map($this->findMessage(...), $this->ids(Sql::select(
            "SELECT id FROM {$this->messages} WHERE dialog_id = :dialog AND number = :number ORDER BY position",
            ['dialog' => $dialogId, 'number' => $number],
        )))));
    }

    public function addEdit(string $messageId, string|null $chosen): void
    {
        $this->change($this->messages, $messageId, ['is_edit' => true, 'chosen' => $chosen]);
    }

    public function addInvitation(InvitationRecord $invitation): void
    {
        $this->database->execute((new Rows())->insert($this->invitations, [
            'hash' => $invitation->hash,
            'scenario' => $invitation->scenario,
            'start' => $invitation->start,
            'expires_at' => $invitation->expiresAt,
        ]));
    }

    public function takeInvitation(string $hash, DateTimeImmutable $now): InvitationRecord|null
    {
        /** @var array{hash: string, scenario: string, start: string, expires_at: DateTimeImmutable}|null $row */
        $row = $this->database->fetchOne(Sql::delete(
            <<<SQL
                DELETE FROM {$this->invitations}
                WHERE hash = :hash AND {$this->invitations->getDateTime('expires_at')->greater($now)}
                RETURNING hash, scenario, start, expires_at
                SQL,
            ['hash' => $hash],
        ));

        return $row === null
            ? null
            : new InvitationRecord($row['hash'], $row['scenario'], $row['start'], $row['expires_at']);
    }

    public function forget(DateTimeImmutable $before): void
    {
        $this->forgetDialogs(Sql::select(
            "SELECT * FROM {$this->dialogs} WHERE state IS NULL AND {$this->dialogs->getDateTime('asked_at')->less($before)}",
        ));

        foreach ([[$this->events, 'at'], [$this->invitations, 'expires_at']] as [$table, $time]) {
            $this->database->execute(
                (new Rows())->from($table)->where($table->getDateTime($time)->less($before))->delete($table),
            );
        }
    }

    public function forgetChat(Chat $chat): void
    {
        $this->forgetDialogs(Sql::select(
            "SELECT * FROM {$this->dialogs} WHERE channel = :channel AND address = :address",
            $this->chat($chat),
        ));
    }

    public function forgetPerson(string $channel, string $person): void
    {
        $this->forgetDialogs(Sql::select(
            "SELECT * FROM {$this->dialogs} WHERE channel = :channel AND person = :person",
            ['channel' => $channel, 'person' => $person],
        ));
    }

    public function forgetUser(string $user): void
    {
        $this->forgetDialogs(Sql::select("SELECT * FROM {$this->dialogs} WHERE user_id = :user", ['user' => $user]));
    }

    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): MessageRecord|null
    {
        $message = $this->messages;
        $earlier = $message->copy();
        $rows = (new Rows(limit: 1))
            ->from($message)
            ->where($message->getDateTime('finished_at')->isNull());
        // messages of a chat go one after another
        $waited = $rows->correlate(
            $earlier,
            $earlier->getDateTime('finished_at')->isNull()
                ->and($earlier->getString('channel')->equals($message->getString('channel')))
                ->and($earlier->getString('address')->equals($message->getString('address')))
                ->and($earlier->getInteger('position')->less($message->getInteger('position'))),
        );
        $id = $this->take($rows->where($waited->exists()->not()), 'hidden_until', $now, $until, $chat);

        return $id === null ? null : $this->findMessage($id);
    }

    public function addSent(string $id, string $sentId, DateTimeImmutable $now): void
    {
        $message = $this->findMessage($id);

        if ($message !== null) {
            $this->database->execute((new Rows())->insert($this->sent, [
                ...$this->chat($message->chat),
                'id' => $sentId,
                'message_id' => $id,
                'part' => count($message->sentIds),
            ]));
        }
    }

    public function postpone(string $id, DateTimeImmutable $until): void
    {
        $this->change($this->messages, $id, ['hidden_until' => $until]);
    }

    public function finish(string $id, Reason|null $reason, DateTimeImmutable $now): void
    {
        $this->change($this->messages, $id, ['finished_at' => $now, 'reason' => $reason?->value]);
    }

    public function leaseEdit(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): EditRecord|null
    {
        $rows = (new Rows(limit: 1))
            ->from($this->messages)
            ->where($this->messages->getBoolean('is_edit'))
            ->where($this->messages->getDateTime('finished_at')->isNull()->not())
            ->where($this->messages->getString('reason')->isNull());
        $id = $this->take($rows, 'edit_until', $now, $until, $chat);
        $message = $id === null ? null : $this->findMessage($id);

        if ($message === null) {
            return null;
        }

        /** @var string|null $chosen */
        $chosen = $this->database->fetchValue(
            Sql::select("SELECT chosen FROM {$this->messages} WHERE id = :id", ['id' => $id]),
        );

        return new EditRecord($message, $chosen);
    }

    public function postponeEdit(string $id, DateTimeImmutable $until): void
    {
        $this->change($this->messages, $id, ['edit_until' => $until]);
    }

    public function finishEdit(string $id, DateTimeImmutable $now): void
    {
        $this->change($this->messages, $id, ['is_edit' => false]);
    }

    public function lastMessage(Chat $chat): MessageRecord|null
    {
        /** @var string|null $id */
        $id = $this->database->fetchValue(Sql::select(
            <<<SQL
                SELECT id FROM {$this->messages} WHERE channel = :channel AND address = :address
                ORDER BY position DESC LIMIT 1
                SQL,
            $this->chat($chat),
        ));

        return $id === null ? null : $this->findMessage($id);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Two at once take two messages.
     *
     * @param string $hidden the column that hides a message from others
     */
    private function take(
        Rows $rows,
        string $hidden,
        DateTimeImmutable $now,
        DateTimeImmutable $until,
        Chat|null $chat,
    ): string|null {
        $message = $this->messages;
        $since = $message->getDateTime($hidden);
        $rows->where($since->isNull()->or($since->lessOrEquals($now)));

        if ($chat !== null) {
            $rows
                ->where($message->getString('channel')->equals($chat->channel))
                ->where($message->getString('address')->equals($chat->address));
        }

        $search = $rows
            ->orderBy($message->getDateTime('created_at'))
            ->orderBy($message->getInteger('position'))
            ->lock(LockMode::Update, LockWait::SkipLocked)
            ->select(['id' => $message->getString('id')]);

        return $this->database->transaction(function () use ($search, $hidden, $until): string|null {
            $id = $this->ids($search)[0] ?? null;

            if ($id !== null) {
                $this->change($this->messages, $id, [$hidden => $until]);
            }

            return $id;
        }, self::ISOLATION, attempts: self::ATTEMPTS);
    }

    private function nextPosition(Table $table, Chat $chat): int
    {
        /** @var int */
        return $this->database->fetchValue(Sql::select(
            "SELECT COALESCE(MAX(position), 0) + 1 AS next FROM {$table} WHERE channel = :channel AND address = :address",
            $this->chat($chat),
        ));
    }

    /**
     * @param array<string, bool|DateTimeImmutable|string|null> $values
     */
    private function change(Table $table, string $id, array $values): void
    {
        $this->database->execute(
            (new Rows())->from($table)->where($table->getString('id')->equals($id))->update($table, $values),
        );
    }

    private function forgetDialogs(Statement $search): void
    {
        foreach ($this->dialogs($search) as $dialog) {
            $this->atomically($dialog->chat, function () use ($dialog): void {
                $id = ['id' => $dialog->id];
                $this->database->execute(Sql::delete(
                    <<<SQL
                        DELETE FROM {$this->sent} s
                        WHERE EXISTS (FROM {$this->messages} m WHERE m.id = s.message_id AND m.dialog_id = :id)
                        SQL,
                    $id,
                ));
                $this->database->execute(Sql::delete("DELETE FROM {$this->messages} WHERE dialog_id = :id", $id));
                $this->database->execute(Sql::delete("DELETE FROM {$this->dialogs} WHERE id = :id", $id));
            });
        }
    }

    /**
     * @return array{channel: string, address: string}
     */
    private function chat(Chat $chat): array
    {
        return ['channel' => $chat->channel, 'address' => $chat->address];
    }

    /**
     * @return list<string>
     */
    private function ids(Statement $query): array
    {
        /** @var list<string> */
        return array_column($this->database->fetchAll($query), 'id');
    }

    /**
     * @return list<DialogRecord>
     */
    private function dialogs(Statement $query): array
    {
        /**
         * @var list<array{id: string, channel: string, address: string, person: string|null, scenario: string,
         *     number: int, state: string|null, result: string|null, created_at: DateTimeImmutable,
         *     asked_at: DateTimeImmutable, remind_at: DateTimeImmutable|null, reminders: int, undelivered: int,
         *     user_id: string|null, waiting: string|null, language: string|null}> $rows
         */
        $rows = $this->database->fetchAll($query);

        return array_map(static fn (array $row): DialogRecord => new DialogRecord(
            $row['id'],
            new Chat($row['channel'], $row['address']),
            $row['person'],
            $row['scenario'],
            $row['number'],
            $row['state'],
            $row['result'],
            $row['created_at'],
            $row['asked_at'],
            $row['remind_at'],
            $row['reminders'],
            $row['undelivered'],
            $row['user_id'],
            $row['waiting'],
            $row['language'],
        ), $rows);
    }
}
