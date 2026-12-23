<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Scenario\Finish;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;

/**
 * Asks nothing: takes the person over and ends. It also serves "/cancel".
 */
final readonly class SupportScenario implements ScenarioInterface
{
    public static function steps(): array
    {
        return ['bye' => Bye::class];
    }

    public function start(Chat $chat, array $context): Transition
    {
        return new Finish($context, new Bye());
    }

    public function answer(Turn $turn): Transition
    {
        return new Finish();
    }
}
