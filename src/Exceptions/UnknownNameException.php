<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

use function sprintf;

/**
 * There is no class for a start, or for a name from a storage.
 */
final class UnknownNameException extends LogicException implements DialogsExceptionInterface
{
    public function __construct(string $kind, string $name)
    {
        parent::__construct(sprintf('There is no %s "%s" in the scenarios.', $kind, $name));
    }
}
