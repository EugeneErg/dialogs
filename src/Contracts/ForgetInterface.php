<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;

/**
 * Deletes what is no longer needed or no longer wanted. The engine never calls it: how long to keep is for the
 * application to decide.
 *
 * Takes the lock of each chat it touches, or an answer that comes at this very moment would bring the dialog back.
 */
interface ForgetInterface
{
    /**
     * Dialogs that were over before the moment with their messages, events and invitations of that age. Until then one may
     * still reply to the last words of a dialog. An event that comes again after it is handled again: keep them for days,
     * not minutes.
     */
    public function forget(DateTimeImmutable $before): void;

    /**
     * All the dialogs of a chat, those that go on too.
     */
    public function forgetChat(Chat $chat): void;

    /**
     * All the dialogs of a person in a messenger, in any chat. Those that belong to a whole chat stay.
     */
    public function forgetPerson(string $channel, string $person): void;

    /**
     * All the dialogs of a user of the application, in any messenger.
     */
    public function forgetUser(string $user): void;
}
