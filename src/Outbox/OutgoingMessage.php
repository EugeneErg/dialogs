<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Outbox;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;

/**
 * A step to be sent, or sent already.
 */
final readonly class OutgoingMessage
{
    /**
     * @param array<string, mixed> $data of the step
     * @param string|null $replyTo the id in the messenger of the message it answers
     */
    public function __construct(
        public string $id,
        public Chat $chat,
        public string $dialogId,
        public string $scenario,
        public string $step,
        public array $data,
        public string|null $replyTo,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
