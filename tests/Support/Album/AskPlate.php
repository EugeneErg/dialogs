<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Album;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * One photo is enough.
 */
#[Step('claim.plate')]
final readonly class AskPlate implements StepInterface
{
    public function message(): Message
    {
        return Message::text('A photo of the plate?');
    }
}
