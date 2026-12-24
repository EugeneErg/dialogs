<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Card;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Transition\Repeat;

#[Scenario('card')]
final readonly class CardScenario
{
    public function start(CardStart $start): AskCard
    {
        return new AskCard($start->order);
    }

    public function number(AskCard $step, int $number): AskName
    {
        return new AskName($step->order, (string) $number);
    }

    public function name(AskName $step, string $name): CardAdded
    {
        return new CardAdded($step->order, $step->card, $name);
    }

    public function back(AskCard|AskName $step, Stale $stale): AskCard|Repeat
    {
        return $stale->step instanceof AskCard ? $stale->step : new Repeat();
    }
}
