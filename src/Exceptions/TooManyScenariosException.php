<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

/**
 * Scenarios hand a person over to each other without end.
 */
final class TooManyScenariosException extends LogicException implements DialogsExceptionInterface
{
    /**
     * @param list<class-string> $path
     */
    public function __construct(array $path)
    {
        parent::__construct('Scenarios go round without a question: ' . implode(' → ', $path) . '.');
    }
}
