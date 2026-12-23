<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Scenario\Ask;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;

final class RecordingScenario implements ScenarioInterface
{
    /**
     * @var list<Turn>
     */
    public array $turns = [];

    public static function steps(): array
    {
        return ['size' => AskSize::class, 'address' => AskAddress::class];
    }

    public function start(Chat $chat, array $context): Transition
    {
        return new Ask(new AskSize());
    }

    public function answer(Turn $turn): Transition
    {
        $this->turns[] = $turn;

        return new Ask(new AskAddress('40'));
    }
}
