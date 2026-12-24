<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Menu;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('menu.photo')]
final readonly class AskPhoto implements StepInterface
{
    public function __construct(public Dish $dish)
    {
    }

    public function message(): Message
    {
        return Message::text('Show us your table')->asReply();
    }
}
