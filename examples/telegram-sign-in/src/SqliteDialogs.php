<?php

declare(strict_types=1);

namespace Example;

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

/**
 * All that dialogs need of a database.
 */
final readonly class SqliteDialogs implements ForgetInterface, OutboxStorageInterface, StorageInterface
{
    private const string TIME = 'Y-m-d H:i:s.u';

    public function __construct(private Database $database)
    {
    }

    /**
     * SQLite has one writer at a time: stricter than a lock of a chat.
     */
    public function atomically(Chat $chat, callable $work): mixed
    {
        return $this->database->transaction($work);
    }

    public function remember(Chat $chat, string $eventId, DateTimeImmutable $now): bool
    {
        return $this->database->execute(
            <<<'SQL'
                INSERT INTO events VALUES (:channel, :address, :id, 1, 0, :now)
                ON CONFLICT (channel, address, id) DO UPDATE SET handled = 1 WHERE events.handled = 0
                SQL,
            [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
        ) === 1;
    }

    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int
    {
        return $this->database->row(
            <<<'SQL'
                INSERT INTO events VALUES (:channel, :address, :id, 0, 1, :now)
                ON CONFLICT (channel, address, id) DO UPDATE SET failures = events.failures + 1 RETURNING failures
                SQL,
            [...$this->chat($chat), 'id' => $eventId, 'now' => $this->time($now)],
        )?->int('failures') ?? 0;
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
        $this->database->execute(
            <<<'SQL'
                INSERT INTO dialogs VALUES (
                    :id, :channel, :address, :person, :scenario, :number, :state, :result, :created, :asked,
                    (SELECT COALESCE(MAX(position), 0) + 1 FROM dialogs WHERE channel = :channel AND address = :address),
                    :remind, :reminders, :undelivered, :user, :waiting, :language
                )
                ON CONFLICT (id) DO UPDATE SET number = excluded.number, state = excluded.state, result = excluded.result,
                    asked_at = excluded.asked_at, position = excluded.position, remind_at = excluded.remind_at,
                    reminders = excluded.reminders, undelivered = excluded.undelivered, user_id = excluded.user_id,
                    waiting = excluded.waiting, language = excluded.language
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
        return array_map(static fn (Row $row): string => $row->string('id'), $this->database->rows(
            'SELECT id FROM dialogs WHERE remind_at <= :now ORDER BY remind_at LIMIT :limit',
            ['now' => $this->time($now), 'limit' => $limit],
        ));
    }

    public function setReminder(string $dialogId, DateTimeImmutable|null $at): void
    {
        $this->database->execute(
            'UPDATE dialogs SET remind_at = :at WHERE id = :id',
            ['id' => $dialogId, 'at' => $at === null ? null : $this->time($at)],
        );
    }

    public function findMessage(string $id): MessageRecord|null
    {
        $row = $this->database->rows('SELECT * FROM messages WHERE id = :id', ['id' => $id])[0] ?? null;

        return $row === null ? null : new MessageRecord(
            $row->string('id'),
            new Chat($row->string('channel'), $row->string('address')),
            $row->string('dialog_id'),
            $row->int('number'),
            $row->string('name'),
            $row->string('source'),
            $row->string('content'),
            $this->makeTime($row->string('created_at')),
            $row->stringOrNull('reply_to'),
            array_map(
                static fn (Row $sent): string => $sent->string('id'),
                $this->database->rows('SELECT id FROM sent WHERE message_id = :id ORDER BY part', ['id' => $id]),
            ),
            $row->stringOrNull('finished_at') === null ? null : $this->makeTime($row->string('finished_at')),
        );
    }

    public function addMessage(MessageRecord $message): void
    {
        $this->database->execute(
            <<<'SQL'
                INSERT INTO messages (id, channel, address, dialog_id, number, name, source, content, created_at, reply_to, position)
                VALUES (:id, :channel, :address, :dialog, :number, :name, :source, :content, :created, :reply,
                    (SELECT COALESCE(MAX(position), 0) + 1 FROM messages WHERE channel = :channel AND address = :address))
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
        $row = $this->database->row(
            'SELECT message_id FROM sent WHERE channel = :channel AND address = :address AND id = :id',
            [...$this->chat($chat), 'id' => $sentId],
        );

        return $row === null ? null : $this->findMessage($row->string('message_id'));
    }

    public function findQuestion(string $dialogId, int $number): array
    {
        return $this->messages($this->database->rows(
            'SELECT id FROM messages WHERE dialog_id = :dialog AND number = :number ORDER BY position',
            ['dialog' => $dialogId, 'number' => $number],
        ));
    }

    public function addEdit(string $messageId, string|null $chosen): void
    {
        $this->database->execute(
            'UPDATE messages SET is_edit = 1, chosen = :chosen WHERE id = :id',
            ['id' => $messageId, 'chosen' => $chosen],
        );
    }

    public function addInvitation(InvitationRecord $invitation): void
    {
        $this->database->execute('INSERT INTO invitations VALUES (:hash, :scenario, :start, :expires)', [
            'hash' => $invitation->hash,
            'scenario' => $invitation->scenario,
            'start' => $invitation->start,
            'expires' => $this->time($invitation->expiresAt),
        ]);
    }

    public function takeInvitation(string $hash, DateTimeImmutable $now): InvitationRecord|null
    {
        $row = $this->database->rows(
            'DELETE FROM invitations WHERE hash = :hash AND expires_at > :now RETURNING *',
            ['hash' => $hash, 'now' => $this->time($now)],
        )[0] ?? null;

        return $row === null ? null : new InvitationRecord(
            $row->string('hash'),
            $row->string('scenario'),
            $row->string('start'),
            $this->makeTime($row->string('expires_at')),
        );
    }

    public function forget(DateTimeImmutable $before): void
    {
        $this->forgetDialogs('state IS NULL AND asked_at < :before', ['before' => $this->time($before)]);
        $this->database->execute('DELETE FROM events WHERE at < :before', ['before' => $this->time($before)]);
        $this->database->execute('DELETE FROM invitations WHERE expires_at < :before', ['before' => $this->time($before)]);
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
        return $this->messages($this->database->rows(
            <<<'SQL'
                UPDATE messages SET hidden_until = :until WHERE id = (
                    SELECT id FROM messages AS message
                    WHERE finished_at IS NULL AND (hidden_until IS NULL OR hidden_until <= :now)
                        AND (:channel IS NULL OR (channel = :channel AND address = :address))
                        AND NOT EXISTS (
                            SELECT 1 FROM messages AS earlier
                            WHERE earlier.finished_at IS NULL AND earlier.position < message.position
                                AND earlier.channel = message.channel AND earlier.address = message.address
                        )
                    ORDER BY created_at, position LIMIT 1
                ) RETURNING id
                SQL,
            $this->leaseOf($now, $until, $chat),
        ))[0] ?? null;
    }

    public function addSent(string $id, string $sentId, DateTimeImmutable $now): void
    {
        $this->database->execute(
            <<<'SQL'
                INSERT INTO sent (channel, address, id, message_id, part)
                SELECT channel, address, :sent, id, (SELECT COUNT(*) FROM sent WHERE message_id = :id)
                FROM messages WHERE id = :id
                SQL,
            ['id' => $id, 'sent' => $sentId],
        );
    }

    public function postpone(string $id, DateTimeImmutable $until): void
    {
        $this->database->execute('UPDATE messages SET hidden_until = :until WHERE id = :id', ['id' => $id, 'until' => $this->time($until)]);
    }

    public function finish(string $id, Reason|null $reason, DateTimeImmutable $now): void
    {
        $this->database->execute(
            'UPDATE messages SET finished_at = :now, reason = :reason WHERE id = :id',
            ['id' => $id, 'now' => $this->time($now), 'reason' => $reason?->value],
        );
    }

    public function leaseEdit(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): EditRecord|null
    {
        $row = $this->database->rows(
            <<<'SQL'
                UPDATE messages SET edit_until = :until WHERE id = (
                    SELECT id FROM messages
                    WHERE is_edit = 1 AND finished_at IS NOT NULL AND reason IS NULL
                        AND (edit_until IS NULL OR edit_until <= :now)
                        AND (:channel IS NULL OR (channel = :channel AND address = :address))
                    ORDER BY created_at, position LIMIT 1
                ) RETURNING id, chosen
                SQL,
            $this->leaseOf($now, $until, $chat),
        )[0] ?? null;
        $message = $row === null ? null : $this->findMessage($row->string('id'));

        return $message === null ? null : new EditRecord($message, $row->stringOrNull('chosen'));
    }

    public function postponeEdit(string $id, DateTimeImmutable $until): void
    {
        $this->database->execute('UPDATE messages SET edit_until = :until WHERE id = :id', ['id' => $id, 'until' => $this->time($until)]);
    }

    public function finishEdit(string $id, DateTimeImmutable $now): void
    {
        $this->database->execute('UPDATE messages SET is_edit = 0 WHERE id = :id', ['id' => $id]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function forgetDialogs(string $where, array $parameters): void
    {
        foreach ($this->database->rows('SELECT id, channel, address FROM dialogs WHERE ' . $where, $parameters) as $row) {
            $this->atomically(new Chat($row->string('channel'), $row->string('address')), function () use ($row): void {
                $id = ['id' => $row->string('id')];
                $this->database->execute('DELETE FROM sent WHERE message_id IN (SELECT id FROM messages WHERE dialog_id = :id)', $id);
                $this->database->execute('DELETE FROM messages WHERE dialog_id = :id', $id);
                $this->database->execute('DELETE FROM dialogs WHERE id = :id', $id);
            });
        }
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
     * @param list<Row> $rows
     *
     * @return list<MessageRecord>
     */
    private function messages(array $rows): array
    {
        return array_values(array_filter(
            array_map(fn (Row $row): MessageRecord|null => $this->findMessage($row->string('id')), $rows),
        ));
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
        return array_map(fn (Row $row): DialogRecord => new DialogRecord(
            $row->string('id'),
            new Chat($row->string('channel'), $row->string('address')),
            $row->stringOrNull('person'),
            $row->string('scenario'),
            $row->int('number'),
            $row->stringOrNull('state'),
            $row->stringOrNull('result'),
            $this->makeTime($row->string('created_at')),
            $this->makeTime($row->string('asked_at')),
            $row->stringOrNull('remind_at') === null ? null : $this->makeTime($row->string('remind_at')),
            $row->int('reminders'),
            $row->int('undelivered'),
            $row->stringOrNull('user_id'),
            $row->stringOrNull('waiting'),
            $row->stringOrNull('language'),
        ), $this->database->rows($sql, $parameters));
    }
}
