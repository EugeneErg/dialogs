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
     * The scenario has come to its end: the result is in the outcome.
     */
    case Finished;

    /**
     * The dialog has ended without a result: the listener is told why.
     */
    case Closed;

    /**
     * The event has been handled before.
     */
    case Duplicate;

    /**
     * An answer to a question that has been passed, and the scenario has no method for Stale. Nothing has changed.
     */
    case Stale;

    /**
     * No dialog waits for it.
     */
    case Ignored;

    /**
     * It has failed too many times and is put aside, so that the chat may go on. The dialog is where it was.
     */
    case Failed;
}
