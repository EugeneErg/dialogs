<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pay;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Transition\Repeat;
use EugeneErg\Dialogs\Turn;

#[Scenario('pay')]
final readonly class PayScenario
{
    public function start(PayStart $start): AskAmount
    {
        return new AskAmount();
    }

    public function amount(AskAmount $step, int $amount, Turn $turn): AskConsent
    {
        return new AskConsent($amount, $turn->understood);
    }

    public function noAmount(AskAmount $step, Unclear $answer): Repeat
    {
        return new Repeat('It is not a sum: ' . $answer->text);
    }

    public function consent(AskConsent $step, Consent $consent): AskAmount|Paid
    {
        return $consent === Consent::Pay ? new Paid($step->amount) : new AskAmount();
    }
}
