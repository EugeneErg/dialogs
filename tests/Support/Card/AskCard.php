<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Card;

use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('card.number')]
#[Sensitive]
final readonly class AskCard implements StepInterface
{
    public function __construct(public int $order)
    {
    }

    public function message(): Message
    {
        return Message::text('The number of the card?');
    }
}
