<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Chat;

/**
 * Who of the users of the application writes.
 */
interface UsersInterface
{
    /**
     * Asked at every message until the answer is not null: the person may sign in in the middle of a talk.
     *
     * @param string $person the id of the person in the messenger
     *
     * @return string|null the id of the user
     */
    public function userOf(Chat $chat, string $person): string|null;
}
