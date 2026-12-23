<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

enum DialogStatus: string
{
    /**
     * Waits for an answer. The only status that can change.
     */
    case Active = 'active';

    /**
     * The scenario has come to its end.
     */
    case Finished = 'finished';

    /**
     * Another dialog was started instead.
     */
    case Cancelled = 'cancelled';

    /**
     * The scenario has handed the person over to another one.
     */
    case Switched = 'switched';
}
