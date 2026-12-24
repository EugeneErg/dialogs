<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Journal\Heard;
use EugeneErg\Dialogs\Journal\Said;

/**
 * Keeps the talk: for an operator, for a dispute, for a model that needs the context. It is personal data: keep it only
 * when there is a reason, and delete it in time.
 *
 * Called inside the transaction of the storage: the talk and the dialog are saved together, or neither is.
 */
interface JournalInterface
{
    public function heard(Heard $line): void;

    public function said(Said $line): void;
}
