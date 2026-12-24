<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

use InvalidArgumentException;

/**
 * What a messenger can do. What does not fit is laid out in another way, never cut.
 */
final readonly class Limits
{
    /**
     * @param int $text the longest text of one message, in UTF-16 units, as messengers count
     * @param int $caption the longest text under an attachment; 0 when they cannot be together
     * @param int $buttons how many buttons one message may have; 0 when there are none
     * @param int $label the longest text of a button
     * @param bool $hasLinks whether a button may open a site
     * @param bool $hasStyles whether a text may be bold and have links
     * @param bool $hasAttachments whether files may be sent
     * @param bool $canEdit whether a sent message may be changed
     */
    public function __construct(
        public int $text = 4096,
        public int $caption = 1024,
        public int $buttons = 100,
        public int $label = 64,
        public bool $hasLinks = true,
        public bool $hasStyles = true,
        public bool $hasAttachments = true,
        public bool $canEdit = true,
    ) {
        if ($text < 20 || $caption < 0 || $buttons < 0 || $label < 1) {
            throw new InvalidArgumentException('Nothing can be said within such limits.');
        }
    }
}
