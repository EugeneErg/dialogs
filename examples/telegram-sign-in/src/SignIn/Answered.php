<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('sign-in.answered')]
final readonly class Answered implements ResultInterface
{
    public function __construct(public Answer $answer)
    {
    }

    public function message(): Message
    {
        return Message::text(match ($this->answer) {
            Answer::Approved => 'Done, go back to the site.',
            Answer::Declined => 'Nobody was let in.',
            Answer::Unknown => 'The code is wrong or has expired. Get a new one on the site.',
        });
    }
}
