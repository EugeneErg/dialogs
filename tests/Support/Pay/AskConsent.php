<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pay;

use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

#[Step('pay.consent')]
#[ExactAnswer]
final readonly class AskConsent implements StepInterface
{
    public function __construct(public int $amount, public string|null $understood = null)
    {
    }

    public function message(): Message
    {
        return Message::text("Pay {$this->amount}?")->choices(...Consent::cases());
    }
}
