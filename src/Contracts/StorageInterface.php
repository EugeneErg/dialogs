<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;

/**
 * Where dialogs live. Check an implementation by Testing\StoragePromises.
 */
interface StorageInterface
{
    /**
     * Runs $work in a transaction that holds a lock of the chat: events of one chat are handled one after another. All
     * is rolled back when $work throws. When the database gives up because of a conflict, it is for the storage to try
     * again: an exception that comes out counts as a failure of the event.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function atomically(Chat $chat, callable $work): mixed;

    /**
     * Remembers an event of the chat. Called inside atomically().
     *
     * @return bool false when it is remembered already
     */
    public function remember(Chat $chat, string $eventId, DateTimeImmutable $now): bool;

    /**
     * Counts a failure of an event. Called outside atomically(): the count must outlive the rollback.
     *
     * @return int how many times the event has failed, with this one
     */
    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int;

    public function findDialog(string $id): DialogRecord|null;

    /**
     * Dialogs of the chat that are not over, the last saved first.
     *
     * @return list<DialogRecord>
     */
    public function findActive(Chat $chat): array;

    /**
     * Adds a dialog or replaces the one with its id.
     */
    public function saveDialog(DialogRecord $dialog): void;

    /**
     * Dialogs whose $remindAt has come, the earliest first.
     *
     * @return list<string> ids
     */
    public function findSilent(DateTimeImmutable $now, int $limit): array;

    /**
     * Changes only $remindAt. Unlike saveDialog(), the dialog keeps its place in findActive().
     */
    public function setReminder(string $dialogId, DateTimeImmutable|null $at): void;

    public function findMessage(string $id): MessageRecord|null;

    /**
     * The message by the id of any of its parts in the messenger.
     */
    public function findSent(Chat $chat, string $sentId): MessageRecord|null;

    /**
     * All the messages that ask the question: it may have been repeated.
     *
     * @return list<MessageRecord>
     */
    public function findQuestion(string $dialogId, int $number): array;

    /**
     * Adds what is said to a person. Messages of a chat are sent in the order they were added.
     */
    public function addMessage(MessageRecord $message): void;

    /**
     * Asks to take the buttons of a message away once it is sent.
     *
     * @param string|null $chosen the answer to write in place of them
     */
    public function addEdit(string $messageId, string|null $chosen): void;

    /**
     * Called outside atomically(): nobody knows the chat yet.
     */
    public function addInvitation(InvitationRecord $invitation): void;

    /**
     * Gives an invitation and deletes it. Two people may open one link at the same moment in two chats, and only one of
     * them gets it. When the work is rolled back, the invitation is there again.
     *
     * @return InvitationRecord|null null when there is none, or its time has passed
     */
    public function takeInvitation(string $hash, DateTimeImmutable $now): InvitationRecord|null;
}
