<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

/**
 * Why a message has not come to a person.
 */
enum Reason: string
{
    /**
     * The person does not want to hear from us, or there is no such chat.
     */
    case Blocked = 'blocked';

    /**
     * Too long since the person has written: WhatsApp lets one answer for a day.
     */
    case WindowClosed = 'window-closed';

    /**
     * The messenger does not take such a message, or it cannot be laid out within the limits.
     */
    case Invalid = 'invalid';

    /**
     * It failed to go for so long that nobody waits for it.
     */
    case Expired = 'expired';
}
