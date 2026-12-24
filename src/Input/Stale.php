<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

use BackedEnum;
use EugeneErg\Dialogs\Contracts\StepInterface;

/**
 * The person answers a question that has been passed. A method may give $step back to return to it. Without a method for
 * it nothing happens: an old button "Pay" pays nothing.
 */
final readonly class Stale
{
    /**
     * @param BackedEnum|Choice|string|null $answer what was chosen or written; null when there was no text
     */
    public function __construct(
        public StepInterface $step,
        public BackedEnum|Choice|string|null $answer,
    ) {
    }
}
