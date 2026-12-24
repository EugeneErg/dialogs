<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('pizza.payment')]
final readonly class WaitPayment implements StepInterface
{
    public function __construct(public int $order)
    {
    }

    public function message(): Message
    {
        return Message::text('Waiting for the payment');
    }
}
