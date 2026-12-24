<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Album;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * Takes no files.
 */
#[Step('claim.story')]
final readonly class AskStory implements StepInterface
{
    public function __construct(public string $plate)
    {
    }

    public function message(): Message
    {
        return Message::text('What has happened?');
    }
}
