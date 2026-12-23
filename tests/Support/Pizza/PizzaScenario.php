<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Scenario\Ask;
use EugeneErg\Dialogs\Scenario\Finish;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\SwitchTo;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;
use RuntimeException;

use function in_array;

final readonly class PizzaScenario implements ScenarioInterface
{
    public static function steps(): array
    {
        return ['size' => AskSize::class, 'address' => AskAddress::class, 'bye' => Bye::class];
    }

    public function start(Chat $chat, array $context): Transition
    {
        return new Ask(new AskSize());
    }

    public function answer(Turn $turn): Transition
    {
        $text = $turn->message->text ?? '';

        if ($text === 'fail') {
            throw new RuntimeException('The scenario has failed.');
        }

        if ($text === 'human') {
            return new SwitchTo('support', ['from' => 'pizza']);
        }

        if ($turn->step instanceof AskAddress) {
            return new Finish(
                ['size' => $turn->step->size, 'address' => $text, 'context' => $turn->context],
                new Bye(),
                asReply: true,
            );
        }

        return in_array($text, ['30', '40'], true)
            ? new Ask(new AskAddress($text), asReply: true)
            : new Ask(new AskSize(again: true));
    }
}
