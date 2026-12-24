<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

use function sprintf;

/**
 * A question has a button that no method of the scenario takes.
 */
final class DeadOptionException extends LogicException implements DialogsExceptionInterface
{
    public function __construct(string $step, string $label, string $type)
    {
        parent::__construct(
            sprintf('%s offers "%s", but the scenario has no method for %s at this step.', $step, $label, $type),
        );
    }
}
