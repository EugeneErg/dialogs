<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Phrase;

#[Result('taxi.ordered')]
final readonly class TaxiOrdered implements ResultInterface
{
    public function __construct(public Car $car, public bool $hasSeat)
    {
    }

    public function message(): Message
    {
        return Message::text(new Phrase('taxi.ordered', ['car' => $this->car->label()]));
    }
}
