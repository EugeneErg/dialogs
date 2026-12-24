<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Question;

/**
 * Understands a free speech, by a language model for example. It is asked only when the text is no answer by itself, and
 * outside the transaction: it may take its time.
 */
interface InterpreterInterface
{
    /**
     * Writes what the person means as if they had answered exactly: the label of a button, a number, a date as
     * 2026-12-31 or 2026-12-31 18:30. The answer is then read as a text of the person: what does not suit the question is
     * not taken, whatever the model says and whatever the person has told it.
     *
     * @return string|null null when it is not an answer to the question
     */
    public function understand(Question $question, string $text): string|null;
}
