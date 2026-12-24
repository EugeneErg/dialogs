<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Span;

/**
 * Exactly one message of a messenger, within its limits.
 */
final readonly class Outgoing
{
    /**
     * @param string $name of the step or the result that says it: a channel may give one of them a look of its own
     * @param list<Span> $spans empty only when there is an attachment
     * @param list<Button> $buttons
     * @param string|null $replyTo the id of the message to quote
     */
    public function __construct(
        public string $name,
        public array $spans,
        public Attachment|null $attachment = null,
        public array $buttons = [],
        public string|null $replyTo = null,
    ) {
    }

    /**
     * The text without its look.
     */
    public function plain(): string
    {
        return implode('', array_map(static fn (Span $span): string => $span->text, $this->spans));
    }
}
