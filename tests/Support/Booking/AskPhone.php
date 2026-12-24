<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('phone.ask')]
final readonly class AskPhone implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What is your phone?');
    }
}
