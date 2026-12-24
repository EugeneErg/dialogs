<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;

/**
 * Gives messages to those who send them. It works on the same tables as StorageInterface, and one class may be both.
 */
interface OutboxStorageInterface
{
    /**
     * Takes the oldest message that is not finished and hides it from others until $until. A message waits while an
     * earlier one of its chat is not finished, so that they come in order. Must be atomic: two senders never get the
     * same message.
     *
     * @param Chat|null $chat of this chat only
     */
    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): MessageRecord|null;

    /**
     * A part of the message has been sent.
     */
    public function addSent(string $id, string $sentId, DateTimeImmutable $now): void;

    /**
     * Hides the message until then: the messenger asks to wait.
     */
    public function postpone(string $id, DateTimeImmutable $until): void;

    /**
     * Nothing more is to be done with the message.
     *
     * @param Reason|null $reason why it has not come to the person; null when it has
     */
    public function finish(string $id, Reason|null $reason, DateTimeImmutable $now): void;

    /**
     * Takes an edit in the same way. Only of a message that has come to the person; edits do not wait for each other.
     */
    public function leaseEdit(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): EditRecord|null;

    public function postponeEdit(string $id, DateTimeImmutable $until): void;

    public function finishEdit(string $id, DateTimeImmutable $now): void;
}
