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
    ) {
    }

    public function isActive(): bool
    {
        return $this->state !== null;
    }
}
