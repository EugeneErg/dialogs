<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\SwitchTo;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;

final readonly class LoopScenario implements ScenarioInterface
{
    public static function steps(): array
    {
        return [];
    }

    public function start(Chat $chat, array $context): Transition
    {
        return new SwitchTo('loop');
    }

    public function answer(Turn $turn): Transition
    {
        return new SwitchTo('loop');
    }
}
