<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pay;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('pay.amount')]
final readonly class AskAmount implements StepInterface
{
    public function message(): Message
    {
        return Message::text('How much?');
    }
}
