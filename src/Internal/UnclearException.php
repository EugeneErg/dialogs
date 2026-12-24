<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Question;
use RuntimeException;

/**
 * Leaves the transaction to ask an interpreter. Never comes out of the engine.
 *
 * @internal
 */
final class UnclearException extends RuntimeException
{
    public function __construct(
        public readonly string $dialogId,
        public readonly int $number,
        public readonly Question $question,
    ) {
        parent::__construct('The text is no answer by itself.');
    }
}
