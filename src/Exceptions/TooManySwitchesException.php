<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

final class TooManySwitchesException extends LogicException implements DialogsExceptionInterface
{
    /**
     * @param list<string> $scenarios
     */
    public function __construct(array $scenarios)
    {
        parent::__construct('Scenarios switch without end: ' . implode(' → ', $scenarios) . '.');
    }
}
