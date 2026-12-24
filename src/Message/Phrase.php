<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * A text in the language of the person: a key, and what to put into it. TextsInterface of the application knows the words.
 *
 * Any other string is said as it is, so a name or an address is never taken for a key.
 */
final readonly class Phrase
{
    /**
     * @param array<string, bool|DateTimeInterface|float|int|Phrase|Span|string|null> $params a Phrase is translated first;
     *                                                                                        a Span keeps its look, wherever
     *                                                                                        the words of the language put it
     */
    public function __construct(
        public string $key,
        public array $params = [],
    ) {
        if (trim($key) === '') {
            throw new InvalidArgumentException('A phrase has an empty key.');
        }
    }
}
