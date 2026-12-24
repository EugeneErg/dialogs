<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('pizza.out-of-area')]
final readonly class OutOfArea implements ResultInterface
{
    public function __construct(public string $address)
    {
    }

    public function message(): Message
    {
        return Message::text('We do not go there');
    }
}
