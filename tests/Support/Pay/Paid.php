<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pay;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('pay.paid')]
final readonly class Paid implements ResultInterface
{
    public function __construct(public int $amount)
    {
    }

    public function message(): Message
    {
        return Message::text('Thank you');
    }
}
