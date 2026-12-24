<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use LogicException;

/**
 * What an input has led to: a question and the state that waits for its answer, or the end. Or nothing, when it is
 * passed.
 *
 * @internal
 */
final readonly class Advance
{
    /**
     * @param list<class-string> $through the starts, steps and results on the way: those of inner scenarios are not seen
     *                                    otherwise
     */
    public function __construct(
        public Message|null $message,
        public State|null $state,
        public ResultInterface|null $result = null,
        public CloseReason|null $reason = null,
        public bool $isPassed = false,
        public array $through = [],
    ) {
    }

    public function step(): StepInterface
    {
        return $this->state?->step() ?? throw new LogicException('The dialog is over.');
    }

    /**
     * False when the same question is asked again.
     */
    public function isMoveFrom(State $state): bool
    {
        return $this->state?->frames !== $state->frames;
    }
}
