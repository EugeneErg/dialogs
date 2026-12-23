<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

/**
 * Says the step and waits for an answer. To ask again, give the same step.
 */
final readonly class Ask implements Transition
{
    /**
     * @param bool $asReply shows it as a reply to the message of the person
     */
    public function __construct(
        public StepInterface $step,
        public bool $asReply = false,
    ) {
    }
}
