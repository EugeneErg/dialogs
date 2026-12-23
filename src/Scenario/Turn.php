<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

use EugeneErg\Dialogs\IncomingMessage;

/**
 * An answer of a person.
 */
final readonly class Turn
{
    /**
     * @param StepInterface $step what the person answers to: the current step, or an earlier one when they reply to its
     *                            message or press its button
     * @param bool $isCurrent false when it is an earlier one; go back to it, or ask the current one again
     * @param StepInterface $current the step the dialog waits on
     * @param array<string, mixed> $context of the start
     */
    public function __construct(
        public IncomingMessage $message,
        public StepInterface $step,
        public bool $isCurrent,
        public StepInterface $current,
        public array $context,
    ) {
    }
}
