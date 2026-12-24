<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('booking.booked')]
final readonly class Booked implements ResultInterface
{
    public function __construct(
        public Day $day,
        public string $time,
        public string|null $phone,
    ) {
    }

    public function message(): Message
    {
        return Message::text('We are waiting for you');
    }
}
