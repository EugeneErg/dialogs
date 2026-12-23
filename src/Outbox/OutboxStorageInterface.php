<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Outbox;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;

interface OutboxStorageInterface
{
    /**
     * Takes the oldest message neither sent nor failed, and hides it from others until $until. A message waits while an
     * earlier one of its chat does, so that they come in order. Must be atomic.
     *
     * @param Chat|null $chat of this chat only
     */
    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): OutgoingMessage|null;

    public function markSent(string $id, string $externalId, DateTimeImmutable $now): void;

    public function markFailed(string $id, DateTimeImmutable $now): void;
}
