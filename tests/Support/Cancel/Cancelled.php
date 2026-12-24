<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Cancel;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('cancelled')]
final readonly class Cancelled implements ResultInterface
{
    public function message(): Message
    {
        return Message::text('Cancelled');
    }
}
