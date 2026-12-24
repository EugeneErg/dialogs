<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;

#[Step('booking.phone')]
final readonly class PickPhone implements SubdialogInterface
{
    public function __construct(public Day $day, public string $time)
    {
    }

    public function start(): PhoneStart
    {
        return new PhoneStart();
    }
}
