<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

/**
 * Scenarios contradict themselves. Thrown when an application starts, with all that is wrong at once.
 */
final class InvalidScenariosException extends LogicException implements DialogsExceptionInterface
{
    /**
     * @param non-empty-list<string> $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct("Scenarios are not right:\n- " . implode("\n- ", $problems));
    }
}
