<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Storage;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;

/**
 * What is said to a person, as it is stored.
 */
final readonly class MessageRecord
{
    /**
     * @param string $id up to 24 letters and digits, cannot be guessed: marks of buttons are made of it
     * @param int $number of the question in the dialog
     * @param string $name of the step or the result that says it
     * @param string $source JSON of the step or the result
     * @param string $content JSON of what is said
     * @param string|null $replyTo the id in the messenger of the message to quote
     * @param list<string> $sentIds the ids in the messenger, in the order of sending: a long message goes in parts
     * @param DateTimeImmutable|null $finishedAt when it was sent or given up
     */
    public function __construct(
        public string $id,
        public Chat $chat,
        public string $dialogId,
        public int $number,
        public string $name,
        public string $source,
        public string $content,
        public DateTimeImmutable $createdAt,
        public string|null $replyTo = null,
        public array $sentIds = [],
        public DateTimeImmutable|null $finishedAt = null,
    ) {
    }
}
