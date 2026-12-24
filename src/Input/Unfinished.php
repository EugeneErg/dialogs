<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

use EugeneErg\Dialogs\CloseReason;

/**
 * A subdialog was closed without a result. Without a method for it the dialog is closed for the same reason.
 */
final readonly class Unfinished
{
    public function __construct(public CloseReason $reason)
    {
    }
}
