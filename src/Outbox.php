<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Contracts\ChannelInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Exceptions\UnknownChannelException;
use EugeneErg\Dialogs\Internal\Layout;
use EugeneErg\Dialogs\Internal\Messages;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Psr\Clock\ClockInterface;
use Throwable;

use function array_slice;
use function count;

/**
 * Sends what the engine has saved. Call answer() after Engine::receive(), and deliver() every minute: it sends what a
 * failure has left. A message may then come twice, but is never lost in silence.
 */
final readonly class Outbox
{
    /**
     * @param Engine $engine hears of the questions that have not come
     * @param array<string, ChannelInterface> $channels by the names in Chat
     * @param DateInterval $lease longer than any sending takes; what has failed is sent again after it
     * @param DateInterval $patience after this long a message is given up
     */
    public function __construct(
        private Engine $engine,
        private OutboxStorageInterface $storage,
        private array $channels,
        private ClockInterface $clock,
        private DateInterval $lease = new DateInterval('PT1M'),
        private DateInterval $patience = new DateInterval('P1D'),
    ) {
    }

    /**
     * Right after Engine::receive(): tells the messenger that the press is taken, and answers the person.
     */
    public function answer(Incoming $message): Delivery
    {
        if ($message->button !== null) {
            try {
                $this->channel($message->chat)->acknowledge($message->chat, $message->eventId);
            } catch (Throwable) {
                // it only stops the spinner on the button, and fails for an old press
            }
        }

        return $this->deliver($message->chat);
    }

    /**
     * @param Chat|null $chat this chat only
     */
    public function deliver(Chat|null $chat = null): Delivery
    {
        $sent = 0;
        $rejected = [];
        $exceptions = [];

        while (true) {
            $now = $this->clock->now();
            $message = $this->storage->lease($now, $now->add($this->lease), $chat);

            if ($message === null) {
                break;
            }

            try {
                $result = $this->send($message);
            } catch (Throwable $exception) {
                $exceptions[] = $exception;
                $result = $message->createdAt->add($this->patience) <= $now
                    ? new Rejected(Reason::Expired, $exception->getMessage())
                    : null;
            }

            if ($result instanceof Later) {
                $this->storage->postpone($message->id, $this->after($result, $now));
            } elseif ($result instanceof Rejected) {
                // the scenario first: if we fall between, the message is refused once more, and nothing is lost
                try {
                    $this->engine->undelivered($message, $result->reason);
                } catch (Throwable $exception) {
                    $exceptions[] = $exception;

                    if ($message->createdAt->add($this->patience) > $now) {
                        continue;
                    }
                }

                $this->storage->finish($message->id, $result->reason, $now);
                $rejected[] = [$message, $result];
            } elseif ($result === true) {
                $this->storage->finish($message->id, null, $now);
                ++$sent;
            }
        }

        $this->edit($chat);

        return new Delivery($sent, $rejected, $exceptions);
    }

    /**
     * @return Later|Rejected|true
     */
    private function send(MessageRecord $message): bool|Later|Rejected
    {
        $channel = $this->channel($message->chat);
        $parts = Layout::of(
            Messages::make($message->content),
            $channel->limits(),
            $message->id,
            $message->name,
            $message->replyTo,
        );

        if ($parts === null) {
            return new Rejected(Reason::Invalid, 'The channel sends no files, and the source of the file is not a URL.');
        }

        // a failure could stop it in the middle: those that have gone are not sent again
        foreach (array_slice($parts, count($message->sentIds)) as $part) {
            $result = $channel->send($message->chat, $part);

            if ($result instanceof Later || $result instanceof Rejected) {
                return $result;
            }

            $this->storage->addSent($message->id, $result->id, $this->clock->now());
        }

        return true;
    }

    /**
     * Takes the buttons away from the questions that have been answered. A failure here harms nobody: such a button does
     * nothing. So it is not repeated.
     */
    private function edit(Chat|null $chat): void
    {
        while (true) {
            $now = $this->clock->now();
            $edit = $this->storage->leaseEdit($now, $now->add($this->lease), $chat);

            if ($edit === null) {
                return;
            }

            try {
                $later = $this->takeButtonsAway($edit);
            } catch (Throwable) {
                $later = null;
            }

            if ($later === null) {
                $this->storage->finishEdit($edit->message->id, $now);
            } else {
                $this->storage->postponeEdit($edit->message->id, $this->after($later, $now));
            }
        }
    }

    private function takeButtonsAway(EditRecord $edit): Later|null
    {
        $message = $edit->message;
        $channel = $this->channel($message->chat);
        $limits = $channel->limits();
        $parts = Layout::of(Messages::make($message->content), $limits, $message->id, $message->name, null) ?? [];
        $part = $parts[count($parts) - 1] ?? null;
        $id = $message->sentIds[count($parts) - 1] ?? null;

        if ($part === null || $id === null || !$limits->canEdit || $part->buttons === []) {
            return null;
        }

        $result = $channel->edit($message->chat, $id, Layout::answered($part, $edit->chosen, $limits));

        return $result instanceof Later ? $result : null;
    }

    private function channel(Chat $chat): ChannelInterface
    {
        return $this->channels[$chat->channel] ?? throw new UnknownChannelException($chat->channel);
    }

    /**
     * A clock of the messenger may be behind ours.
     */
    private function after(Later $later, DateTimeImmutable $now): DateTimeImmutable
    {
        return max($later->until, $now->modify('+1 second'));
    }
}
