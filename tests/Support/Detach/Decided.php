<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * Also the event that closes the question in other channels.
 */
#[Result('detach.decided')]
final readonly class Decided implements ResultInterface
{
    public function __construct(public int $detachment, public bool $isDetached)
    {
    }

    public function message(): Message
    {
        return Message::text($this->isDetached ? 'It is detached' : 'It stays with you');
    }
}
