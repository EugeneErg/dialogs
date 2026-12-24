<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;

#[Result('shop.bought')]
final readonly class Bought implements ResultInterface
{
    public function __construct(public int $order, public Size $size)
    {
    }

    public function message(): Message
    {
        return Message::text("Your order {$this->order} is being cooked");
    }
}
