<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('help.helped')]
final readonly class Helped implements ResultInterface
{
    public function __construct(public string $text)
    {
    }

    public function message(): Message
    {
        return Message::text($this->text);
    }
}
