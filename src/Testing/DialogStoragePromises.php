<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use DateTimeImmutable;
use DomainException;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\Outbox\OutboxStorageInterface;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;

/**
 * The promises of a DialogStorageInterface and an OutboxStorageInterface, for a PHPUnit test of any implementation.
 * Every test begins with an empty storage.
 *
 * It does not check what two processes do at the same moment, the lock of a chat first of all: an implementation must
 * try that by itself.
 */
trait DialogStoragePromises
{
    abstract protected function storage(): DialogStorageInterface;

    /**
     * Of the same tables as storage(); it may be the same object.
     */
    abstract protected function outbox(): OutboxStorageInterface;

    public function testAWorkGivesItsResultAndIsSaved(): void
    {
        $chat = $this->chat();
        $dialog = $this->dialog(1, $chat);

        self::assertSame('given', $this->storage()->atomically($chat, function () use ($dialog): string {
            $this->storage()->saveDialog($dialog);
            self::assertEquals($dialog, $this->storage()->findDialog($dialog->id), 'the work sees what it has written');

            return 'given';
        }));
        self::assertEquals($dialog, $this->storage()->findDialog($dialog->id));
    }

    public function testAFailedWorkLeavesNoTrace(): void
    {
        $chat = $this->chat();
        $dialog = $this->dialog(1, $chat);
        $message = $this->message(1, $dialog);

        try {
            $this->storage()->atomically($chat, function () use ($chat, $dialog, $message): never {
                $this->storage()->remember($chat, '1', $this->now());
                $this->storage()->saveDialog($dialog);
                $this->storage()->addOutgoing($message);

                throw new DomainException('stop');
            });
        } catch (DomainException $exception) {
            self::assertSame('stop', $exception->getMessage());
        }

        self::assertNull($this->storage()->findDialog($dialog->id));
        self::assertNull($this->storage()->findOutgoing($message->id));
        self::assertNull($this->lease());
        self::assertTrue($this->remember($chat, '1'), 'the message can come again');
    }

    public function testAMessageIsRememberedOnceInItsChat(): void
    {
        self::assertTrue($this->remember($this->chat(), 'aZ'));
        self::assertFalse($this->remember($this->chat(), 'aZ'));
        self::assertTrue($this->remember($this->chat(), 'az'), 'ids are compared exactly');
        self::assertTrue($this->remember($this->chat('8'), 'aZ'));
        self::assertTrue($this->remember($this->chat('7', 'whatsapp'), 'aZ'));
    }

    public function testADialogIsGivenAsItWasSaved(): void
    {
        $chat = $this->chat();
        $context = ['text' => "\u{44F} '\"\\", 'nested' => ['list' => [1, 2], 'empty' => []], 'none' => null, 'yes' => true];
        $dialogs = [
            $this->dialog(1, $chat, $context),
            $this->dialog(2, $chat)->ask($this->id(20), $this->now(1)),
            $this->dialog(3, $chat)->ask($this->id(30), $this->now(1))->finish($context, $this->now(2)),
            $this->dialog(4, $chat)->finish([], $this->now(1)),
            $this->dialog(5, $chat)->cancel($this->now(1)),
            $this->dialog(6, $chat)->switch($this->now(1)),
        ];

        foreach ($dialogs as $dialog) {
            $this->save($dialog);
        }

        foreach ($dialogs as $dialog) {
            self::assertEquals($dialog, $this->storage()->findDialog($dialog->id));
        }

        self::assertSame([], $this->storage()->findDialog($this->id(4))?->result, 'an empty result is not null');
        self::assertNull($this->storage()->findDialog($this->id(5))?->result);
        self::assertNull($this->storage()->findDialog($this->id(7)));
    }

    public function testASavedDialogReplacesTheOneWithItsId(): void
    {
        $dialog = $this->dialog(1, $this->chat());
        $this->save($dialog);
        $this->save($dialog->ask($this->id(10), $this->now(1)));

        self::assertEquals([$dialog->ask($this->id(10), $this->now(1))], $this->storage()->findActive($this->chat()));
    }

    /**
     * All at one moment: the time does not tell which was the last.
     */
    public function testActiveDialogsComeFromTheLastChanged(): void
    {
        $chat = $this->chat();
        [$first, $second, $third] = [$this->dialog(1, $chat), $this->dialog(2, $chat), $this->dialog(3, $chat)];

        foreach ([$first, $second, $third, $this->dialog(4, $this->chat('8')), $this->dialog(5, $this->chat('7', 'whatsapp'))] as $dialog) {
            $this->save($dialog);
        }

        self::assertSame([$third->id, $second->id, $first->id], $this->active($chat));
        $this->save($first->ask($this->id(10), $this->now()));
        self::assertSame([$first->id, $third->id, $second->id], $this->active($chat));
        $this->save($third->cancel($this->now()));
        self::assertSame([$first->id, $second->id], $this->active($chat));
        self::assertSame([], $this->active($this->chat('9')));
    }

    public function testAnOutgoingMessageIsGivenAsItWasSaved(): void
    {
        $dialog = $this->dialog(1, $this->chat());
        $this->save($dialog);
        $reply = $this->message(1, $dialog, ['text' => "\u{44F}", 'list' => [], 'none' => null], 'in-1');
        $plain = $this->message(2, $dialog);
        $this->storage()->addOutgoing($reply);
        $this->storage()->addOutgoing($plain);

        self::assertEquals($reply, $this->storage()->findOutgoing($reply->id));
        self::assertEquals($plain, $this->storage()->findOutgoing($plain->id));
        self::assertNull($this->storage()->findOutgoing($this->id(3)));
        self::assertEquals($reply, $this->lease());
    }

    public function testASentMessageIsFoundByItsIdInTheMessenger(): void
    {
        $one = $this->saveWithMessage(1, $this->chat());
        $other = $this->saveWithMessage(2, $this->chat('8'));

        self::assertNull($this->storage()->findSent($this->chat(), '100'));
        $this->outbox()->markSent($one->id, '100', $this->now());
        $this->outbox()->markSent($other->id, '100', $this->now());

        self::assertEquals($one, $this->storage()->findSent($this->chat(), '100'));
        self::assertEquals($other, $this->storage()->findSent($this->chat('8'), '100'), 'ids of two chats may be the same');
        self::assertNull($this->storage()->findSent($this->chat(), '101'));
        self::assertNull($this->storage()->findSent($this->chat('7', 'whatsapp'), '100'));
    }

    /**
     * All at one moment again: messages go in the order they were added.
     */
    public function testMessagesOfAChatGoOneAfterAnother(): void
    {
        $dialog = $this->dialog(1, $this->chat());
        $this->save($dialog);
        [$first, $second] = [$this->message(2, $dialog), $this->message(1, $dialog)];
        $this->storage()->addOutgoing($first);
        $this->storage()->addOutgoing($second);

        self::assertEquals($first, $this->lease());
        self::assertNull($this->lease(), 'the second waits for the first');
        $this->outbox()->markSent($first->id, '100', $this->now());
        self::assertEquals($second, $this->lease());
        $this->outbox()->markSent($second->id, '101', $this->now());
        self::assertNull($this->lease(3600));
    }

    public function testAMessageThatWasNotSentIsGivenAgain(): void
    {
        $message = $this->saveWithMessage(1, $this->chat());

        self::assertEquals($message, $this->lease());
        self::assertNull($this->lease(59));
        self::assertEquals($message, $this->lease(60));
        self::assertNull($this->lease(61), 'it is leased anew');
    }

    public function testAFailedMessageDoesNotHoldTheNext(): void
    {
        $dialog = $this->dialog(1, $this->chat());
        $this->save($dialog);
        [$first, $second] = [$this->message(1, $dialog), $this->message(2, $dialog)];
        $this->storage()->addOutgoing($first);
        $this->storage()->addOutgoing($second);
        $this->lease();
        $this->outbox()->markFailed($first->id, $this->now());

        self::assertEquals($second, $this->lease());
        $this->outbox()->markFailed($second->id, $this->now());
        self::assertNull($this->lease(3600));
    }

    public function testChatsDoNotWaitForEachOther(): void
    {
        $one = $this->saveWithMessage(1, $this->chat());
        $other = $this->saveWithMessage(2, $this->chat('8'));
        $third = $this->saveWithMessage(3, $this->chat('7', 'whatsapp'));

        self::assertEquals($other, $this->lease(chat: $this->chat('8')));
        self::assertNull($this->lease(chat: $this->chat('8')));
        self::assertEquals($one, $this->lease());
        self::assertEquals($third, $this->lease());
        self::assertNull($this->lease());
    }

    private function chat(string $address = '7', string $channel = 'telegram'): Chat
    {
        return new Chat($channel, $address);
    }

    private function now(int $seconds = 0): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . (1767225600 + $seconds));
    }

    /**
     * Such as the engine makes, not in order.
     */
    private function id(int $number): string
    {
        return md5((string) $number);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function dialog(int $number, Chat $chat, array $context = []): Dialog
    {
        return new Dialog($this->id($number), $chat, 'pizza', $context, $this->now(), $this->now());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function message(int $number, Dialog $dialog, array $data = [], string|null $replyTo = null): OutgoingMessage
    {
        return new OutgoingMessage(
            md5('message ' . $number),
            $dialog->chat,
            $dialog->id,
            'pizza',
            'size',
            $data,
            $replyTo,
            $this->now(),
        );
    }

    private function save(Dialog $dialog): void
    {
        $this->storage()->atomically($dialog->chat, fn () => $this->storage()->saveDialog($dialog));
    }

    private function saveWithMessage(int $number, Chat $chat): OutgoingMessage
    {
        $dialog = $this->dialog($number, $chat);
        $message = $this->message($number, $dialog);
        $this->save($dialog);
        $this->storage()->addOutgoing($message);

        return $message;
    }

    private function remember(Chat $chat, string $id): bool
    {
        return $this->storage()->atomically($chat, fn (): bool => $this->storage()->remember($chat, $id, $this->now()));
    }

    /**
     * @return list<string>
     */
    private function active(Chat $chat): array
    {
        return array_map(static fn (Dialog $dialog): string => $dialog->id, $this->storage()->findActive($chat));
    }

    /**
     * For a minute.
     */
    private function lease(int $at = 0, Chat|null $chat = null): OutgoingMessage|null
    {
        return $this->outbox()->lease($this->now($at), $this->now($at + 60), $chat);
    }
}
