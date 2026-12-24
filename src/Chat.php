<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

/**
 * Where a dialog goes on: a channel and an address in it, "telegram" and the id of a chat.
 */
final readonly class Chat
{
    public function __construct(
        public string $channel,
        public string $address,
    ) {
    }

    public function isEqual(self $other): bool
    {
        return $this->channel === $other->channel && $this->address === $other->address;
    }
}
