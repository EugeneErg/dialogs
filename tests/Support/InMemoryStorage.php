<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\DialogStatus;
use EugeneErg\Dialogs\Outbox\OutboxStorageInterface;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;
use Throwable;

use function array_key_exists;

use const JSON_THROW_ON_ERROR;

/**
 * Keeps everything as JSON would: what does not survive it is lost here too.
 */
final class InMemoryStorage implements DialogStorageInterface, OutboxStorageInterface
{
    /**
     * @var array<string, Dialog> in the order of changes
     */
    public array $dialogs = [];

    /**
     * @var array<string, OutgoingMessage>
     */
    public array $outgoing = [];

    /**
     * @var array<string, true>
     */
    private array $remembered = [];

    /**
     * @var array<string, string|null> the id in the messenger; null when it has failed
     */
    private array $done = [];

    /**
     * @var array<string, DateTimeImmutable>
     */
    private array $leases = [];

    public function atomically(Chat $chat, callable $work): mixed
    {
        $before = [$this->dialogs, $this->outgoing, $this->remembered];

        try {
            return $work();
        } catch (Throwable $exception) {
            [$this->dialogs, $this->outgoing, $this->remembered] = $before;

            throw $exception;
        }
    }

    public function remember(Chat $chat, string $messageId, DateTimeImmutable $now): bool
    {
        $key = $chat->channel . '|' . $chat->address . '|' . $messageId;

        if (isset($this->remembered[$key])) {
            return false;
        }

        return $this->remembered[$key] = true;
    }

    public function findActive(Chat $chat): array
    {
        return array_values(array_filter(
            array_reverse($this->dialogs),
            static fn (Dialog $dialog): bool => $dialog->status === DialogStatus::Active
                && $dialog->chat->isEqual($chat),
        ));
    }

    public function findDialog(string $id): Dialog|null
    {
        return $this->dialogs[$id] ?? null;
    }

    public function saveDialog(Dialog $dialog): void
    {
        json_encode([$dialog->context, $dialog->result], JSON_THROW_ON_ERROR);
        unset($this->dialogs[$dialog->id]);
        $this->dialogs[$dialog->id] = $dialog;
    }

    public function addOutgoing(OutgoingMessage $message): void
    {
        /** @var array<string, mixed> $data */
        $data = json_decode(json_encode($message->data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $this->outgoing[$message->id] = new OutgoingMessage(
            $message->id,
            $message->chat,
            $message->dialogId,
            $message->scenario,
            $message->step,
            $data,
            $message->replyTo,
            $message->createdAt,
        );
    }

    public function findOutgoing(string $id): OutgoingMessage|null
    {
        return $this->outgoing[$id] ?? null;
    }

    public function findSent(Chat $chat, string $externalId): OutgoingMessage|null
    {
        foreach ($this->outgoing as $id => $message) {
            if (($this->done[$id] ?? null) === $externalId && $message->chat->isEqual($chat)) {
                return $message;
            }
        }

        return null;
    }

    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): OutgoingMessage|null
    {
        $waiting = [];

        foreach ($this->outgoing as $id => $message) {
            $key = $message->chat->channel . '|' . $message->chat->address;

            if (array_key_exists($id, $this->done)
                || isset($waiting[$key])
                || ($chat !== null && !$message->chat->isEqual($chat))
            ) {
                continue;
            }

            if (isset($this->leases[$id]) && $this->leases[$id] > $now) {
                $waiting[$key] = true;

                continue;
            }

            $this->leases[$id] = $until;

            return $message;
        }

        return null;
    }

    public function markSent(string $id, string $externalId, DateTimeImmutable $now): void
    {
        $this->done[$id] = $externalId;
    }

    public function markFailed(string $id, DateTimeImmutable $now): void
    {
        $this->done[$id] = null;
    }
}
