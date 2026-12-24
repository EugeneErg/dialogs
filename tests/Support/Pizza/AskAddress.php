<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('pizza.address')]
#[RemindAfter('PT1H')]
final readonly class AskAddress implements StepInterface
{
    public function __construct(
        public int $pizza,
        public Size $size,
    ) {
    }

    public function message(): Message
    {
        return Message::text("A pizza of {$this->size->label()}. Where to?");
    }
}
