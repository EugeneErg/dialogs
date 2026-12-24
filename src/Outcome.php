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
     * @param Throwable|null $exception the last one, after Failed
     */
    public function __construct(
        public OutcomeStatus $status,
        public string|null $dialogId = null,
        public StepInterface|null $step = null,
        public ResultInterface|null $result = null,
        public Throwable|null $exception = null,
    ) {
    }
}
