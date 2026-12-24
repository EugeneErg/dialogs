<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

/**
 * Why a dialog has ended.
 */
enum CloseReason: string
{
    /**
     * The scenario has come to a result.
     */
    case Finished = 'finished';

    /**
     * The question cannot come to the person, and the scenario has nothing to say to it.
     */
    case Undelivered = 'undelivered';

    /**
     * The person has begun another one.
     */
    case Replaced = 'replaced';

    /**
     * By Engine::cancel().
     */
    case Cancelled = 'cancelled';
}
