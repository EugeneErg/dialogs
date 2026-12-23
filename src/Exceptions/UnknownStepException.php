<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

use function sprintf;

final class UnknownStepException extends LogicException implements DialogsExceptionInterface
{
    public function __construct(string $scenario, string $step)
    {
        parent::__construct(sprintf('The scenario "%s" has no step "%s" in steps().', $scenario, $step));
    }
}
