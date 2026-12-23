<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Outbox;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Exceptions\UndeliverableException;
use EugeneErg\Dialogs\Scenario\StepInterface;

/**
 * Sends to one messenger: makes a text and buttons out of a step.
 */
interface ChannelInterface
{
    /**
     * @return string the id of the message in the messenger, the one a reply to it brings
     *
     * @throws UndeliverableException when it will never be delivered: the person has blocked the bot. After any other
     *                                exception it is sent again later
     */
    public function send(Chat $chat, StepInterface $step, string|null $replyTo): string;
}
