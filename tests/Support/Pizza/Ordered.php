<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('pizza.ordered')]
final readonly class Ordered implements ResultInterface
{
    public function __construct(public int $order)
    {
    }

    public function message(): Message
    {
        return Message::text('Paid, we are cooking!');
    }
}
