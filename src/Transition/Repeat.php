<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Transition;

use EugeneErg\Dialogs\Message\Phrase;

/**
 * Asks the current question again.
 */
final readonly class Repeat
{
    /**
     * @param Phrase|string $note said before the question: why it is asked again
     */
    public function __construct(public Phrase|string $note = '')
    {
    }
}
