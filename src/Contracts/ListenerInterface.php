<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Closed;

/**
 * Hears of the end of a dialog, whatever has ended it.
 */
interface ListenerInterface
{
    /**
     * Runs in the transaction of the storage: what it writes to the same database is saved together with the end of the
     * dialog, and an exception leaves the dialog as it was. It must not call anything that cannot be undone.
     */
    public function closed(Closed $dialog): void;
}
