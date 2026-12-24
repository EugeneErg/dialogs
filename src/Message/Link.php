<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use InvalidArgumentException;

/**
 * A button that opens a site. Nobody tells us that it was pressed.
 */
final readonly class Link
{
    /**
     * @param Phrase|null $phrase to be said instead of the label; of() fills it
     */
    public function __construct(
        public string $label,
        public string $url,
        public Phrase|null $phrase = null,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException('A link has an empty label.');
        }

        Span::checkUrl($url);
    }

    public static function of(Phrase|string $label, string $url): self
    {
        return $label instanceof Phrase ? new self($label->key, $url, $label) : new self($label, $url);
    }
}
