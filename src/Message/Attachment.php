<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

use InvalidArgumentException;

/**
 * A file to be sent. It is stored with the message, so it is not the content but where to take it.
 */
final readonly class Attachment
{
    /**
     * @param string $source a URL, a path, an id in the messenger: what the channels of the application understand
     * @param string|null $name the person sees
     */
    public function __construct(
        public AttachmentKind $kind,
        public string $source,
        public string|null $name = null,
    ) {
        if ($source === '') {
            throw new InvalidArgumentException('An attachment must have a source.');
        }
    }

    public static function image(string $source): self
    {
        return new self(AttachmentKind::Image, $source);
    }

    public static function document(string $source, string $name): self
    {
        return new self(AttachmentKind::Document, $source, $name);
    }
}
