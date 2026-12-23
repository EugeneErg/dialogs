<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateTimeImmutable;

/**
 * What a person has sent, made by the application out of a webhook it has checked. A press of a button is a message too:
 * the answer in $data, and the message with the button in $replyTo.
 */
final readonly class IncomingMessage
{
    /**
     * @param string $id unique in the chat: a message that comes twice is handled once
     * @param string|null $replyTo the id of our message this one answers
     * @param array<string, mixed> $data anything else for scenarios: buttons, files, what the application knows
     */
    public function __construct(
        public Chat $chat,
        public string $id,
        public DateTimeImmutable $sentAt,
        public string|null $text = null,
        public string|null $replyTo = null,
        public array $data = [],
    ) {
    }
}
