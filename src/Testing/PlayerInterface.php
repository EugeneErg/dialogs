<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use EugeneErg\Dialogs\Question;

/**
 * Plays a person who talks to a scenario. Behind it may stand a language model with a part: "you are in a hurry, make
 * mistakes and change your mind".
 */
interface PlayerInterface
{
    /**
     * @param list<Line> $talk all that has been said before the question, and the question
     *
     * @return string|null what to write; the label of a button presses it; null when the person leaves
     */
    public function answer(Question $question, array $talk): string|null;
}
