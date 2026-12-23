<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Outbox;

use DateInterval;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Exceptions\UndeliverableException;
use EugeneErg\Dialogs\Exceptions\UnknownChannelException;
use EugeneErg\Dialogs\Scenario\Scenarios;
use Psr\Clock\ClockInterface;

/**
 * Sends what the engine has said. Call it after Engine for the chat, and from time to time for all of them: this sends
 * what was left by a failure. A message may then come twice, but never gets lost.
 */
final readonly class Outbox
{
    /**
     * @param array<string, ChannelInterface> $channels by the names in Chat
     * @param DateInterval $lease longer than any sending takes; a message that failed is sent again after it
     */
    public function __construct(
        private OutboxStorageInterface $storage,
        private Scenarios $scenarios,
        private array $channels,
        private ClockInterface $clock,
        private DateInterval $lease = new DateInterval('PT1M'),
    ) {
    }

    /**
     * @return int how many messages were sent
     */
    public function deliver(Chat|null $chat = null): int
    {
        $sent = 0;

        while (($message = $this->lease($chat)) !== null) {
            $channel = $this->channels[$message->chat->channel]
                ?? throw new UnknownChannelException($message->chat->channel);

            try {
                $externalId = $channel->send(
                    $message->chat,
                    $this->scenarios->makeStep($message->scenario, $message->step, $message->data),
                    $message->replyTo,
                );
            } catch (UndeliverableException) {
                $this->storage->markFailed($message->id, $this->clock->now());

                continue;
            }

            $this->storage->markSent($message->id, $externalId, $this->clock->now());
            ++$sent;
        }

        return $sent;
    }

    private function lease(Chat|null $chat): OutgoingMessage|null
    {
        $now = $this->clock->now();

        return $this->storage->lease($now, $now->add($this->lease), $chat);
    }
}
