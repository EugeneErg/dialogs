<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('pizza.abandoned')]
final readonly class Abandoned implements ResultInterface
{
    public function message(): Message|null
    {
        return null;
    }
}
