<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use EugeneErg\Dialogs\DialogStatus;
use LogicException;

use function sprintf;

final class DialogClosedException extends LogicException implements DialogsExceptionInterface
{
    public function __construct(string $id, DialogStatus $status)
    {
        parent::__construct(sprintf('The dialog "%s" is %s and cannot be changed.', $id, $status->value));
    }
}
