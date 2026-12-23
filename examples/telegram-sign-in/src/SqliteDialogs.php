<?php

declare(strict_types=1);

namespace Example;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\DialogStatus;
use EugeneErg\Dialogs\Outbox\OutboxStorageInterface;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;

use const JSON_THROW_ON_ERROR;

final readonly class SqliteDialogs implements DialogStorageInterface, OutboxStorageInterface
{
    public function __construct(private Database $database)
    {
    }

    public function atomically(Chat $chat, callable $work): mixed
    {
        return $this->database->transaction($work);
    }

    public function remember(Chat $chat, string $messageId, DateTimeImmutable $now): bool
    {
        return $this->database->execute(
            'INSERT INTO messages VALUES (:channel, :address, :id, :now) ON CONFLICT DO NOTHING',
            [...$this->chat($chat), 'id' => $messageId, 'now' => $now->getTimestamp()],
        ) === 1;
    }

    public function findActive(Chat $chat): array
    {
        return array_map($this->makeDialog(...), $this->database->rows(
            <<<'EOD'
                SELECT * FROM dialogs WHERE channel = :channel AND address = :address AND status = 'active'
                             ORDER BY position DESC
                EOD,
            $this->chat($chat),
        ));
    }

    public function findDialog(string $id): Dialog|null
    {
        $row = $this->database->row('SELECT * FROM dialogs WHERE id = :id', ['id' => $id]);

        return $row === null ? null : $this->makeDialog($row);
    }

    public function saveDialog(Dialog $dialog): void
    {
        // a replaced row gets a new position: it becomes the last changed
        $this->database->execute(
            <<<'EOD'
                REPLACE INTO dialogs (id, channel, address, scenario, context, status, question, result, created_at,
                                updated_at)
                             VALUES (:id, :channel, :address, :scenario, :context, :status, :question, :result, :created, :updated)
                EOD,
            [
                ...$this->chat($dialog->chat),
                'id' => $dialog->id,
                'scenario' => $dialog->scenario,
                'context' => json_encode($dialog->context, JSON_THROW_ON_ERROR),
                'status' => $dialog->status->value,
                'question' => $dialog->question,
                'result' => $dialog->result === null ? null : json_encode($dialog->result, JSON_THROW_ON_ERROR),
                'created' => $dialog->createdAt->getTimestamp(),
                'updated' => $dialog->updatedAt->getTimestamp(),
            ],
        );
    }

    public function addOutgoing(OutgoingMessage $message): void
    {
        $this->database->execute(
            <<<'EOD'
                INSERT INTO outgoing (id, channel, address, dialog_id, scenario, step, data, reply_to, created_at)
                             VALUES (:id, :channel, :address, :dialog, :scenario, :step, :data, :reply, :created)
                EOD,
            [
                ...$this->chat($message->chat),
                'id' => $message->id,
                'dialog' => $message->dialogId,
                'scenario' => $message->scenario,
                'step' => $message->step,
                'data' => json_encode($message->data, JSON_THROW_ON_ERROR),
                'reply' => $message->replyTo,
                'created' => $message->createdAt->getTimestamp(),
            ],
        );
    }

    public function findOutgoing(string $id): OutgoingMessage|null
    {
        $row = $this->database->row('SELECT * FROM outgoing WHERE id = :id', ['id' => $id]);

        return $row === null ? null : $this->makeOutgoing($row);
    }

    public function findSent(Chat $chat, string $externalId): OutgoingMessage|null
    {
        $row = $this->database->row(
            'SELECT * FROM outgoing WHERE channel = :channel AND address = :address AND external_id = :id',
            [...$this->chat($chat), 'id' => $externalId],
        );

        return $row === null ? null : $this->makeOutgoing($row);
    }

    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): OutgoingMessage|null
    {
        $row = $this->database->transaction(fn (): Row|null => $this->database->row(
            <<<'EOD'
                UPDATE outgoing SET leased_until = :until WHERE id = (
                                SELECT id FROM outgoing AS message
                                WHERE done_at IS NULL
                                    AND (leased_until IS NULL OR leased_until <= :now)
                                    AND (:channel IS NULL OR (channel = :channel AND address = :address))
                                    AND NOT EXISTS (
                                        SELECT 1 FROM outgoing AS earlier
                                        WHERE earlier.done_at IS NULL AND earlier.position < message.position
                                            AND earlier.channel = message.channel AND earlier.address = message.address
                                    )
                                ORDER BY position LIMIT 1
                             ) RETURNING *
                EOD,
            [
                'channel' => $chat?->channel,
                'address' => $chat?->address,
                'now' => $now->getTimestamp(),
                'until' => $until->getTimestamp(),
            ],
        ));

        return $row === null ? null : $this->makeOutgoing($row);
    }

    public function markSent(string $id, string $externalId, DateTimeImmutable $now): void
    {
        $this->database->execute(
            'UPDATE outgoing SET external_id = :external, done_at = :now WHERE id = :id',
            ['external' => $externalId, 'now' => $now->getTimestamp(), 'id' => $id],
        );
    }

    public function markFailed(string $id, DateTimeImmutable $now): void
    {
        $this->database->execute(
            'UPDATE outgoing SET done_at = :now WHERE id = :id',
            ['now' => $now->getTimestamp(), 'id' => $id],
        );
    }

    /**
     * @return array{channel: string, address: string}
     */
    private function chat(Chat $chat): array
    {
        return ['channel' => $chat->channel, 'address' => $chat->address];
    }

    private function makeDialog(Row $row): Dialog
    {
        return new Dialog(
            id: $row->string('id'),
            chat: new Chat($row->string('channel'), $row->string('address')),
            scenario: $row->string('scenario'),
            context: $row->json('context'),
            createdAt: $row->time('created_at'),
            updatedAt: $row->time('updated_at'),
            status: DialogStatus::from($row->string('status')),
            question: $row->stringOrNull('question'),
            result: $row->stringOrNull('result') === null ? null : $row->json('result'),
        );
    }

    private function makeOutgoing(Row $row): OutgoingMessage
    {
        return new OutgoingMessage(
            id: $row->string('id'),
            chat: new Chat($row->string('channel'), $row->string('address')),
            dialogId: $row->string('dialog_id'),
            scenario: $row->string('scenario'),
            step: $row->string('step'),
            data: $row->json('data'),
            replyTo: $row->stringOrNull('reply_to'),
            createdAt: $row->time('created_at'),
        );
    }
}
