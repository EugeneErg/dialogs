<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('booking.time')]
#[RemindAfter('PT1H', 'PT3H')]
final readonly class AskTime implements StepInterface
{
    public function __construct(public Day $day, public bool $isShort = false)
    {
    }

    public function message(): Message
    {
        return Message::text($this->isShort ? 'Time?' : 'What time shall we wait for you?');
    }
}
