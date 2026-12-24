<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;

#[Step('shop.size')]
#[RemindAfter('PT1H')]
final readonly class AskSizes implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What size?')->choices(...Size::cases());
    }
}
