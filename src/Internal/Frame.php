<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;

/**
 * One scenario of a dialog: that of a subdialog lies over the one that has called it.
 *
 * @internal
 */
final readonly class Frame
{
    /**
     * @param class-string $scenario
     * @param StepInterface|SubdialogInterface|null $step null only while the scenario starts
     * @param list<StepInterface|SubdialogInterface> $history the steps before, for Back
     */
    public function __construct(
        public string $scenario,
        public StepInterface|SubdialogInterface|null $step = null,
        public array $history = [],
    ) {
    }

    public function to(StepInterface|SubdialogInterface $step): self
    {
        return new self(
            $this->scenario,
            $step,
            $this->step === null ? [] : [...$this->history, $this->step],
        );
    }

    public function back(): self|null
    {
        $history = $this->history;
        $step = array_pop($history);

        return $step === null ? null : new self($this->scenario, $step, $history);
    }
}
