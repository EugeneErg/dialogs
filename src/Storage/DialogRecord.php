<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Storage;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;

/**
 * A dialog as it is stored. A storage does not look into $state and $result: they are JSON.
 */
final readonly class DialogRecord
{
    /**
     * @param string|null $person who answers; null when anybody in the chat may
     * @param string $scenario the name it began with
     * @param int $number of the question, grows when another one is asked: tells old buttons from those that work
     * @param string|null $state null when the dialog is over
     * @param string|null $result null until it is over
     * @param DateTimeImmutable $askedAt when the question was asked for the last time
     * @param DateTimeImmutable|null $remindAt when to look whether the person is silent
     * @param int $reminders how many times the silence has been heard since the question
     * @param int $undelivered how many questions in a row have not come to the person
     * @param string|null $user of the application
     * @param string|null $waiting the id of the dialog that waits for the end of this one
     * @param string|null $language of the person, as the messenger has told it
     */
    public function __construct(
        public string $id,
        public Chat $chat,
        public string|null $person,
        public string $scenario,
        public int $number,
        public string|null $state,
        public string|null $result,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $askedAt,
        public DateTimeImmutable|null $remindAt = null,
        public int $reminders = 0,
        public int $undelivered = 0,
        public string|null $user = null,
        public string|null $waiting = null,
        public string|null $language = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->state !== null;
    }

    public function of(string|null $user, string|null $language): self
    {
        return new self(
            $this->id,
            $this->chat,
            $this->person,
            $this->scenario,
            $this->number,
            $this->state,
            $this->result,
            $this->createdAt,
            $this->askedAt,
            $this->remindAt,
            $this->reminders,
            $this->undelivered,
            $user,
            $this->waiting,
            $language,
        );
    }
}
