<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('pizza.size')]
#[RemindAfter('PT1H', 'P1D')]
final readonly class AskSize implements StepInterface
{
    public function __construct(public int $pizza)
    {
    }

    public function message(): Message
    {
        return Message::text('What size?')->choices(...Size::cases());
    }
}
