<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Menu;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('menu.served')]
final readonly class Served implements ResultInterface
{
    public function __construct(
        public Dish $dish,
        public string $photo,
        public string $caption,
    ) {
    }

    public function message(): Message
    {
        return Message::text('Bon appetit!')->asReply();
    }
}
