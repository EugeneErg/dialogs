<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use LogicException;

use function sprintf;

final class UnknownChannelException extends LogicException implements DialogsExceptionInterface
{
    public function __construct(string $name)
    {
        parent::__construct(sprintf('There is no channel "%s".', $name));
    }
}
