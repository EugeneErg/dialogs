<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Survey;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('survey.word')]
final readonly class AskWord implements StepInterface
{
    /**
     * @param list<string> $words
     */
    public function __construct(public array $words = [])
    {
    }

    public function message(): Message
    {
        return Message::text('Another word?');
    }
}
