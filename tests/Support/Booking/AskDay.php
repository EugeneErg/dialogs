<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('booking.day')]
final readonly class AskDay implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What day?')->choices(...Day::cases());
    }
}
