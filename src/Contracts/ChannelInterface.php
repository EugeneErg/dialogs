<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Channel\Sent;
use EugeneErg\Dialogs\Chat;

/**
 * Sends to one messenger. Any exception means that nobody knows whether the message has come: it is sent again.
 */
interface ChannelInterface
{
    public function limits(): Limits;

    public function send(Chat $chat, Outgoing $message): Later|Rejected|Sent;

    /**
     * Makes a sent message look like $message. Called only when the limits let it.
     *
     * @param string $id of Sent
     */
    public function edit(Chat $chat, string $id, Outgoing $message): Later|Rejected|Sent;

    /**
     * Tells the messenger that a press of a button has been taken: without it the button of Telegram goes on spinning.
     * Does nothing where there is no such thing.
     */
    public function acknowledge(Chat $chat, string $eventId): void;
}
