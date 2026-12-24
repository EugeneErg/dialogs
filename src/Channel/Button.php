<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

/**
 * Has either a mark or a URL.
 */
final readonly class Button
{
    /**
     * @param string|null $mark comes back in Incoming::$button when the person presses it; at most 29 bytes
     */
    public function __construct(
        public string $label,
        public string|null $mark = null,
        public string|null $url = null,
    ) {
    }
}
