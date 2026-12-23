<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Storage;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;

interface DialogStorageInterface
{
    /**
     * Runs $work in a transaction that holds a lock of the chat: messages of one chat are handled one after another.
     * Everything is rolled back when $work throws.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function atomically(Chat $chat, callable $work): mixed;

    /**
     * Remembers the message.
     *
     * @return bool false when it is remembered already
     */
    public function remember(Chat $chat, string $messageId, DateTimeImmutable $now): bool;

    /**
     * Active dialogs of the chat, the last changed first.
     *
     * @return list<Dialog>
     */
    public function findActive(Chat $chat): array;

    public function findDialog(string $id): Dialog|null;

    /**
     * Adds the dialog or replaces the one with its id.
     */
    public function saveDialog(Dialog $dialog): void;

    /**
     * Adds a message for the outbox.
     */
    public function addOutgoing(OutgoingMessage $message): void;

    public function findOutgoing(string $id): OutgoingMessage|null;

    /**
     * The sent message with this id in the messenger.
     */
    public function findSent(Chat $chat, string $externalId): OutgoingMessage|null;
}
