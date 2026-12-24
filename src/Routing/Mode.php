<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Routing;

/**
 * What becomes of the dialog that goes on when another one begins.
 */
enum Mode
{
    /**
     * It is closed, with those that wait for it.
     */
    case Replace;

    /**
     * It waits, and then asks its question again. A question older than Engine::$idle is not asked: nobody remembers it.
     */
    case Interrupt;

    /**
     * It goes on too. The text of the person goes to the one that was the last to ask.
     */
    case Beside;
}
