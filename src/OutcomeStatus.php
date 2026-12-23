<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

enum OutcomeStatus
{
    /**
     * The dialog waits for the next answer.
     */
    case Asked;

    /**
     * The dialog has ended: its result is in $dialog->result.
     */
    case Finished;

    /**
     * The message has been handled before.
     */
    case Duplicate;

    /**
     * No dialog waits for the message, and it starts none.
     */
    case Ignored;
}
