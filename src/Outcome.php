<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use Throwable;

/**
 * What an event has led to.
 */
final readonly class Outcome
{
    /**
     * @param StepInterface|null $step the question that waits now, after Asked
     * @param ResultInterface|null $result after Finished
     * @param Throwable|null $exception the last one, after Failed; otherwise that of the interpreter, and the text was
     *                                  taken as it is: write it to a log
     */
    public function __construct(
        public OutcomeStatus $status,
        public string|null $dialogId = null,
        public StepInterface|null $step = null,
        public ResultInterface|null $result = null,
        public Throwable|null $exception = null,
    ) {
    }

    /**
     * @internal
     */
    public function withException(Throwable|null $exception): self
    {
        return new self($this->status, $this->dialogId, $this->step, $this->result, $exception);
    }
}
