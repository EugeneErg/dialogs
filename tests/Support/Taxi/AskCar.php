<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Phrase;
use EugeneErg\Dialogs\Message\Span;

#[Step('taxi.car')]
#[RemindAfter('PT1H')]
final readonly class AskCar implements StepInterface
{
    public function __construct(public string $name)
    {
    }

    public function message(): Message
    {
        return Message::text(new Phrase('taxi.car', ['name' => Span::bold($this->name)]))
            ->choices(...Car::cases())
            ->link(new Phrase('taxi.prices'), 'https://a.b/c')
            ->afterAnswer(AfterAnswer::ShowChosen);
    }
}
