<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Routing\Open;

/**
 * What a message of a person begins. It is called inside the transaction, with the chat locked: no network here. It may be
 * called twice for one message, and must only decide, not do.
 */
interface RouterInterface
{
    /**
     * Before anything else, even in the middle of a dialog: "/start", "cancel". Null when it is no command.
     */
    public function command(Incoming $message): Open|null;

    /**
     * The person replies to a dialog that is over: "cancel it" under "Your order 5 is being cooked".
     *
     * @param ResultInterface $about what that dialog has ended with
     *
     * @return Open|null null sends it to other()
     */
    public function reply(ResultInterface $about, Incoming $message): Open|null;

    /**
     * No dialog waits for it, or the one that does has given Pass.
     */
    public function other(Incoming $message): Open|null;
}
