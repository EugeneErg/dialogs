<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Phrase;

#[Step('taxi.extra')]
final readonly class AskExtra implements StepInterface
{
    public function __construct(public string $name, public Car $car)
    {
    }

    public function message(): Message
    {
        return Message::text(new Phrase('taxi.extra'))->choices(...Car::cases(), ...Extra::cases());
    }
}
