<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Turn;

/**
 * Begins with the very message that has brought the person here.
 */
#[Scenario('support')]
final readonly class SupportScenario
{
    public function start(SupportStart $start, Turn $turn): AskMore
    {
        return new AskMore($turn->message?->text() ?? '', $start->order, [$turn->user ?? '-']);
    }

    public function more(AskMore $step, string $text, Turn $turn): AskMore|Helped
    {
        return $text === 'no'
            ? new Helped('Glad to help ' . implode(', ', [...$step->users, $turn->user ?? '-']))
            : new AskMore($text, $step->order, [...$step->users, $turn->user ?? '-']);
    }
}
