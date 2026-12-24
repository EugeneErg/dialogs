<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Message\Message;

/**
 * A question and all that is known by the time it is asked. A readonly class with the attribute Step.
 */
interface StepInterface
{
    /**
     * Must not go to a database or a network: a scenario puts into the step whatever the question needs.
     */
    public function message(): Message;
}
