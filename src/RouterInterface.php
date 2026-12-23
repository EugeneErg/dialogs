<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

/**
 * Which scenario a message starts.
 */
interface RouterInterface
{
    /**
     * Asked first, whatever dialog goes on: for commands like "/order". Null lets the current dialog have the message.
     */
    public function command(IncomingMessage $message): Start|null;

    /**
     * Asked when no dialog waits for the message. Null ignores it.
     */
    public function fallback(IncomingMessage $message): Start|null;
}
