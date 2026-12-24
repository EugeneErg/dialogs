<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('booking.missed')]
final readonly class Missed implements ResultInterface
{
    public function __construct(public string $why)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}
