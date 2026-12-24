<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Menu;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Message;

#[Step('menu.dish')]
final readonly class AskDish implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What will you have?')
            ->attach(Attachment::image('https://a.b/1.png'), Attachment::image('https://a.b/2.png'))
            ->choices(...Dish::cases())
            ->afterAnswer(AfterAnswer::ShowChosen);
    }
}
