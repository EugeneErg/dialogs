<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

use DateTimeImmutable;

/**
 * The messenger asks to wait. The next messages of the chat wait too, other chats do not.
 */
final readonly class Later
{
    public function __construct(public DateTimeImmutable $until)
    {
    }
}
