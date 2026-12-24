<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Transition;

/**
 * Asks the current question again.
 */
final readonly class Repeat
{
    /**
     * @param string $note said before the question: why it is asked again
     */
    public function __construct(public string $note = '')
    {
    }
}
