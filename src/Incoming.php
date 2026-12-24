<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateTimeImmutable;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Text;

/**
 * What a person has done in a messenger: written, or pressed a button.
 */
final readonly class Incoming
{
    /**
     * @param string $eventId of the event in the messenger: one that comes twice is handled once
     * @param string $person the id of the person in the messenger: in a group they are many
     * @param DateTimeImmutable $sentAt when the person did it, not when it has come to us
     * @param list<object> $parts Text and the like; a channel and an application may have parts of their own
     * @param string|null $button the mark of the pressed button, as it was given to the channel
     * @param string|null $messageId of the message, to quote it; a press of a button has none
     * @param string|null $replyTo the id of our message the person replies to
     * @param string|null $invitation the code of a link made by Engine::invite()
     * @param string|null $language of the person, when the messenger tells it: "ru", "pt-BR"
     * @param string|null $album the same for messages that were sent as one: a messenger may bring three photos as three
     *                           events. Only the first of them may start a dialog or have the question repeated
     */
    public function __construct(
        public Chat $chat,
        public string $eventId,
        public string $person,
        public DateTimeImmutable $sentAt,
        public array $parts = [],
        public string|null $button = null,
        public string|null $messageId = null,
        public string|null $replyTo = null,
        public string|null $invitation = null,
        public string|null $language = null,
        public string|null $album = null,
    ) {
    }

    /**
     * The same event with nothing of what was said.
     */
    public function withoutParts(): self
    {
        return new self(
            $this->chat,
            $this->eventId,
            $this->person,
            $this->sentAt,
            [],
            $this->button,
            $this->messageId,
            $this->replyTo,
            language: $this->language,
            album: $this->album,
        );
    }

    /**
     * What is written in the message, or under its files.
     */
    public function text(): string|null
    {
        foreach ($this->parts as $part) {
            if ($part instanceof Text) {
                return $part->value;
            }

            if ($part instanceof Files && $part->caption !== '') {
                return $part->caption;
            }
        }

        return null;
    }
}
