<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use InvalidArgumentException;

/**
 * A button that opens a site. Nobody tells us that it was pressed.
 */
final readonly class Link
{
    public function __construct(
        public string $label,
        public string $url,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException('A link has an empty label.');
        }

        Span::checkUrl($url);
    }
}
