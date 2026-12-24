<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Contracts\StepInterface;
use LogicException;

/**
 * Where a dialog stands.
 *
 * @internal
 */
final readonly class State
{
    /**
     * @param non-empty-list<Frame> $frames the current scenario is the last one
     */
    public function __construct(public array $frames)
    {
    }

    public function top(): Frame
    {
        return $this->frames[array_key_last($this->frames)];
    }

    public function step(): StepInterface
    {
        $step = $this->top()->step;

        return $step instanceof StepInterface
            ? $step
            : throw new LogicException('A dialog always waits on a question.');
    }
}
