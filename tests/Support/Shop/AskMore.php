<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('support.more')]
final readonly class AskMore implements StepInterface
{
    /**
     * @param list<string> $users who has written
     */
    public function __construct(
        public string $question,
        public int|null $order,
        public array $users,
    ) {
    }

    public function message(): Message
    {
        return Message::text("You ask: {$this->question}. Anything else?");
    }
}
