<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Input\Undelivered;
use EugeneErg\Dialogs\Input\Unfinished;
use EugeneErg\Dialogs\Transition\Repeat;

/**
 * Hears silence and failures of delivery, and lets one go back to the day.
 */
#[Scenario('booking')]
final readonly class BookingScenario
{
    public function start(BookingStart $start): AskDay
    {
        return new AskDay();
    }

    public function day(AskDay $step, Day $day): AskTime
    {
        return new AskTime($day);
    }

    public function time(AskTime $step, string $time): PickPhone
    {
        return new PickPhone($step->day, $time);
    }

    /**
     * The old button is an answer at once.
     */
    public function anotherDay(AskTime $step, Stale $stale): AskDay|AskTime|Repeat
    {
        if (!$stale->step instanceof AskDay) {
            return new Repeat();
        }

        return $stale->answer instanceof Day ? new AskTime($stale->answer) : $stale->step;
    }

    public function silence(AskTime $step, Silence $silence): Missed|Repeat
    {
        return $silence->number === 1 ? new Repeat('Are you here?') : new Missed('silent');
    }

    public function undelivered(AskTime $step, Undelivered $undelivered): AskTime|Missed
    {
        return $undelivered->reason === Reason::Invalid ? new AskTime($step->day, true) : new Missed($undelivered->reason->value);
    }

    public function phone(PickPhone $step, Phone $phone): Booked
    {
        return new Booked($step->day, $step->time, $phone->number);
    }

    public function noPhone(PickPhone $step, Unfinished $unfinished): Booked
    {
        return new Booked($step->day, $step->time, null);
    }
}
