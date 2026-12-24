<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Span;

#[Step('detach.ask')]
#[ExactAnswer]
#[RemindAfter('P7D')]
final readonly class AskDetach implements StepInterface
{
    public function __construct(public int $detachment, public string $address)
    {
    }

    public function message(): Message
    {
        return Message::text(Span::bold($this->address), ' will be detached from your account in 7 days.')
            ->choices(...Answer::cases())
            ->afterAnswer(AfterAnswer::ShowChosen);
    }
}
