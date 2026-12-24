<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Survey;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('survey.words')]
final readonly class Words implements ResultInterface
{
    /**
     * @param list<string> $words
     */
    public function __construct(public array $words)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}
