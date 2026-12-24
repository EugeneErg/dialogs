<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Card;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('card.added')]
final readonly class CardAdded implements ResultInterface
{
    public function __construct(
        public int $order,
        #[Sensitive]
        public string|null $card,
        #[Sensitive]
        public string $name = '',
    ) {
    }

    public function message(): Message
    {
        return Message::text('The card is added');
    }
}
