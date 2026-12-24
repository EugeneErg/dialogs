<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Journal;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Message\Message;

/**
 * What we have said to a person. It is not sent yet, and may not come: that is in the storage.
 */
final readonly class Said
{
    /**
     * @param string $name of the step or the result
     */
    public function __construct(
        public Chat $chat,
        public string $dialogId,
        public string|null $user,
        public string $name,
        public Message $message,
        public DateTimeImmutable $at,
    ) {
    }
}
