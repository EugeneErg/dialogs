<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

use EugeneErg\Dialogs\Chat;

/**
 * A script of a dialog. It keeps nothing between calls: what it has to remember goes into the steps.
 *
 * Its methods run in the transaction of the storage: what they write to the same database is saved together with the
 * dialog or not at all. They must not call anything that cannot be undone, a payment for example.
 */
interface ScenarioInterface
{
    /**
     * The names steps are stored under. A name must live as long as dialogs that stand on it.
     *
     * @return array<string, class-string<StepInterface>>
     */
    public static function steps(): array;

    /**
     * @param array<string, mixed> $context
     */
    public function start(Chat $chat, array $context): Transition;

    public function answer(Turn $turn): Transition;
}
