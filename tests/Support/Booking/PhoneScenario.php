<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Scenario;

#[Scenario('phone')]
final readonly class PhoneScenario
{
    public function start(PhoneStart $start): AskPhone
    {
        return new AskPhone();
    }

    public function phone(AskPhone $step, string $phone): Phone
    {
        return new Phone($phone);
    }
}
