<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

/**
 * What an interpreter has made of a text, and of which question it was asked: the dialog could go on meanwhile.
 *
 * @internal
 */
final readonly class Guess
{
    public function __construct(
        public string $dialogId,
        public int $number,
        public string|null $answer,
    ) {
    }

    public function isFor(string $dialogId, int $number): bool
    {
        return $this->dialogId === $dialogId && $this->number === $number;
    }
}
