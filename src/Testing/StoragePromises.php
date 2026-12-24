<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use Closure;
use DateTimeImmutable;
use DomainException;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ForgetInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Throwable;

use function function_exists;
use function sprintf;

use const SIGKILL;

/**
 * The promises of StorageInterface, OutboxStorageInterface and ForgetInterface, for a PHPUnit test of any implementation. Every test begins with empty tables.
 */
trait StoragePromises
{
    abstract protected function storage(): StorageInterface;

    /**
     * Of the same tables, by a connection of its own: it is called in another process, where the connection of storage()
     * must not be touched.
     */
    abstract protected function storageOfAnotherProcess(): StorageInterface;

    /**
     * Of the same tables as storage(); it may be the same object.
     */
    abstract protected function outbox(): OutboxStorageInterface;

    /**
     * As storageOfAnotherProcess().
     */
    abstract protected function outboxOfAnotherProcess(): OutboxStorageInterface;

    /**
     * Of the same tables as storage(); it may be the same object.
     */
    abstract protected function cleaner(): ForgetInterface;

    public function testAWorkGivesItsResultAndIsSaved(): void
    {
        $dialog = $this->dialog(1);

        self::assertSame('given', $this->storage()->atomically($dialog->chat, function () use ($dialog): string {
            $this->storage()->saveDialog($dialog);
            self::assertEquals($dialog, $this->storage()->findDialog($dialog->id), 'the work sees what it has written');

            return 'given';
        }));
        self::assertEquals($dialog, $this->storage()->findDialog($dialog->id));
    }

    public function testAFailedWorkLeavesNoTrace(): void
    {
        $dialog = $this->dialog(1);
        $message = $this->message(1);

        try {
            $this->storage()->atomically($dialog->chat, function () use ($dialog, $message): never {
                $this->storage()->remember($dialog->chat, '1', $this->now());
                $this->storage()->saveDialog($dialog);
                $this->storage()->addMessage($message);

                throw new DomainException('stop');
            });
        } catch (DomainException $exception) {
            self::assertSame('stop', $exception->getMessage(), 'the exception comes out as it was');
        }

        self::assertNull($this->storage()->findDialog($dialog->id));
        self::assertNull($this->storage()->findMessage($message->id));
        self::assertTrue($this->remember($dialog->chat, '1'), 'the event can come again');
    }

    public function testAFailedWorkDoesNotSpoilTheNext(): void
    {
        try {
            $this->storage()->atomically($this->chat(), static fn (): never => throw new DomainException('stop'));
        } catch (DomainException) {
        }

        $this->save($this->dialog(1));
        self::assertNotNull($this->storage()->findDialog($this->dialog(1)->id));
    }

    public function testAnEventIsRememberedOnceInItsChat(): void
    {
        self::assertTrue($this->remember($this->chat(), 'aZ'));
        self::assertFalse($this->remember($this->chat(), 'aZ'));
        self::assertTrue($this->remember($this->chat(), 'az'), 'ids are compared exactly');
        self::assertTrue($this->remember($this->chat(), 'aZ '), 'to the last space');
        self::assertTrue($this->remember($this->chat('8'), 'aZ'));
        self::assertTrue($this->remember($this->chat('7', 'whatsapp'), 'aZ'));
        self::assertTrue($this->remember($this->chat('a'), 'x'));
        self::assertTrue($this->remember($this->chat('A'), 'x'), 'and those of chats');
    }

    public function testFailuresAreCounted(): void
    {
        $count = fn (string $id, Chat $chat): int => $this->storage()->countFailure($chat, $id, $this->now());

        self::assertSame([1, 2, 3], [$count('e', $this->chat()), $count('e', $this->chat()), $count('e', $this->chat())]);
        self::assertSame(1, $count('other', $this->chat()));
        self::assertSame(1, $count('e', $this->chat('8')));
        self::assertTrue($this->remember($this->chat(), 'e'), 'an event that has failed is not handled yet');
        self::assertFalse($this->remember($this->chat(), 'e'));
    }

    public function testADialogIsGivenAsItWasSaved(): void
    {
        $data = '{"text":"' . "\u{44F} \u{1F600} '" . '\\"\\\\\\u0000 %_","nested":{"list":[1,2.0],"empty":[],"object":{}},"none":null}';
        $dialogs = [
            $this->dialog(1, state: $data),
            $this->dialog(2, person: 'Ann', remindAt: $this->moment(60), reminders: 2, undelivered: 3, user: '5', waiting: 'aZ', language: 'pt-BR'),
            $this->dialog(3, state: null, result: $data),
            $this->dialog(4, state: null, result: '{}'),
            $this->dialog(5, state: '"' . str_repeat('long ', 40_000) . '"'),
        ];

        foreach ($dialogs as $dialog) {
            $this->save($dialog);
        }

        foreach ($dialogs as $dialog) {
            self::assertEquals($dialog, $this->storage()->findDialog($dialog->id));
        }

        self::assertNull($this->storage()->findDialog($this->dialog(6)->id));
    }

    public function testASavedDialogReplacesTheOneWithItsId(): void
    {
        $this->save($this->dialog(1));

        foreach ([$this->dialog(1, state: '["changed"]', number: 2, remindAt: $this->moment(60), reminders: 1, undelivered: 1, user: '5'), $this->dialog(1)] as $changed) {
            $this->save($changed);
            self::assertEquals([$changed], $this->storage()->findActive($this->chat()));
        }
    }

    /**
     * All at one moment: the time does not tell which was the last.
     */
    public function testActiveDialogsComeFromTheLastSaved(): void
    {
        foreach ([1, 2, 3] as $number) {
            $this->save($this->dialog($number));
        }

        $this->save($this->dialog(4, chat: $this->chat('8')));
        $this->save($this->dialog(5, chat: $this->chat('7', 'whatsapp')));
        self::assertSame([3, 2, 1], $this->active());

        $this->save($this->dialog(1, number: 2));
        self::assertSame([1, 3, 2], $this->active());

        $this->save($this->dialog(3, state: null, result: '{}'));
        self::assertSame([1, 2], $this->active(), 'those that are over are not active');
        self::assertSame([], $this->storage()->findActive($this->chat('9')));
    }

    public function testSilentDialogsAreFound(): void
    {
        $this->save($this->dialog(1, remindAt: $this->moment(60)));
        $this->save($this->dialog(2, chat: $this->chat('8'), remindAt: $this->moment(30)));
        $this->save($this->dialog(3));
        $ids = fn (int $at, int $limit = 10): array => $this->storage()->findSilent($this->moment($at), $limit);
        [$first, $second] = [$this->dialog(1)->id, $this->dialog(2)->id];

        self::assertSame([], $ids(29));
        self::assertSame([$second], $ids(30));
        self::assertSame([$second, $first], $ids(60), 'the earliest first');
        self::assertSame([$second], $ids(60, 1));

        $this->storage()->setReminder($second, null);
        self::assertSame([$first], $ids(3600));
        $this->storage()->setReminder($first, $this->moment(90));
        self::assertSame([], $ids(89));
        self::assertEquals($this->dialog(1, remindAt: $this->moment(90)), $this->storage()->findDialog($first));
    }

    public function testAReminderDoesNotMakeADialogTheLast(): void
    {
        $this->save($this->dialog(1));
        $this->save($this->dialog(2));
        $this->storage()->setReminder($this->dialog(1)->id, $this->moment(60));

        self::assertSame([2, 1], $this->active());
    }

    public function testAMessageIsGivenAsItWasSaved(): void
    {
        $this->save($this->dialog(1));
        $messages = [$this->message(1), $this->message(2, '{"text":"' . "\u{44F}" . '\\n","options":[]}', replyTo: 'aZ')];

        $this->addMessages(...$messages);

        foreach ($messages as $message) {
            self::assertEquals($message, $this->storage()->findMessage($message->id));
        }

        self::assertNull($this->storage()->findMessage($this->message(3)->id));
    }

    /**
     * Four processes work on one chat at the same moment, and each reads the dialog and writes it back. They get the
     * same events, and between them each has something of its own: the unique event alone would put them in a line, and
     * a storage without a lock would pass.
     */
    public function testProcessesDoNotSpoilAChat(): void
    {
        $events = 30;
        $this->save($this->dialog(1, number: 0));
        $this->inFourProcesses(function (float $begin) use ($events): string {
            $this->handleEvents($events, $begin);

            return '';
        });

        self::assertSame($events + 4 * $events, $this->storageOfAnotherProcess()->findDialog($this->dialog(1)->id)?->number);
    }

    public function testASentMessageIsFoundByItsIdsInTheMessenger(): void
    {
        $this->addMessages($message = $this->message(1), $other = $this->message(2, chat: $this->chat('8')));
        self::assertNull($this->storage()->findSent($this->chat(), '100'));

        $this->outbox()->addSent($message->id, '100', $this->now());
        $this->outbox()->addSent($message->id, '99', $this->now());
        $this->outbox()->addSent($other->id, '100', $this->now());

        $sent = $this->message(1, sentIds: ['100', '99']);
        self::assertEquals($sent, $this->storage()->findMessage($message->id), 'in the order of sending');
        self::assertEquals($sent, $this->storage()->findSent($this->chat(), '100'));
        self::assertEquals($sent, $this->storage()->findSent($this->chat(), '99'));
        self::assertSame($other->id, $this->storage()->findSent($this->chat('8'), '100')?->id, 'ids of two chats may be the same');
        self::assertNull($this->storage()->findSent($this->chat('7', 'whatsapp'), '100'));
    }

    public function testAllCopiesOfAQuestionAreFound(): void
    {
        $this->addMessages($this->message(1), $this->message(2), $this->message(3, number: 2));

        self::assertEquals([$this->message(1), $this->message(2)], $this->storage()->findQuestion($this->dialog(1)->id, 1));
        self::assertSame([], $this->storage()->findQuestion($this->dialog(2)->id, 1));
    }

    /**
     * All at one moment again.
     */
    public function testMessagesOfAChatGoOneAfterAnother(): void
    {
        // the ids are not in the order of adding
        $this->addMessages($this->message(3), $this->message(1), $this->message(2));

        foreach ([3, 1, 2] as $id) {
            self::assertEquals($this->message($id), $this->lease());
            self::assertNull($this->lease(), 'the next waits for this one');
            $this->outbox()->finish($this->message($id)->id, $id === 1 ? Reason::Blocked : null, $this->now());
        }

        self::assertNull($this->lease(3600), 'nothing is given twice');
    }

    public function testAMessageThatWasNotSentIsGivenAgain(): void
    {
        $this->addMessages($this->message(1));

        self::assertNotNull($this->lease());
        self::assertNull($this->lease(59));
        self::assertNotNull($this->lease(60));
        self::assertNull($this->lease(61), 'it is leased anew');
        $this->outbox()->postpone($this->message(1)->id, $this->moment(600));
        self::assertNull($this->lease(599));
        self::assertNotNull($this->lease(600));
    }

    public function testChatsDoNotWaitForEachOther(): void
    {
        $this->addMessages(
            $this->message(1),
            $this->message(2, chat: $this->chat('8')),
            $this->message(3, chat: $this->chat('7', 'whatsapp')),
        );

        self::assertSame($this->message(2)->id, $this->lease(chat: $this->chat('8'))?->id);
        self::assertNull($this->lease(chat: $this->chat('8')));
        self::assertEqualsCanonicalizing(
            [$this->message(1)->id, $this->message(3)->id],
            [$this->lease()?->id, $this->lease()?->id],
        );
        self::assertNull($this->lease());
    }

    public function testAnEditWaitsForTheMessage(): void
    {
        $this->addMessages($this->message(1), $this->message(2, chat: $this->chat('8')), $this->message(3, chat: $this->chat('9')));
        $this->storage()->addEdit($this->message(1)->id, "\u{44F}");
        $this->storage()->addEdit($this->message(2)->id, null);
        self::assertNull($this->leaseEdit(), 'they are not sent yet');

        $this->outbox()->addSent($this->message(1)->id, '100', $this->now());
        $this->outbox()->finish($this->message(1)->id, null, $this->now());
        $this->outbox()->finish($this->message(2)->id, Reason::Blocked, $this->now());
        $this->outbox()->finish($this->message(3)->id, null, $this->now());

        self::assertNull($this->leaseEdit(chat: $this->chat('8')), 'the person has not got it');
        self::assertEquals(new EditRecord($this->message(1, sentIds: ['100'], finishedAt: $this->now()), "\u{44F}"), $this->leaseEdit());
        self::assertNull($this->leaseEdit(59));
        $this->outbox()->postponeEdit($this->message(1)->id, $this->moment(600));
        self::assertNull($this->leaseEdit(599));
        self::assertNotNull($this->leaseEdit(600));
        $this->outbox()->finishEdit($this->message(1)->id, $this->now());
        self::assertNull($this->leaseEdit(3600));
    }

    public function testAnEditDoesNotHoldMessages(): void
    {
        $this->addMessages($this->message(1));
        $this->storage()->addEdit($this->message(1)->id, null);
        $this->outbox()->finish($this->message(1)->id, null, $this->now());
        $this->addMessages($this->message(2));

        self::assertNotNull($this->leaseEdit());
        self::assertEquals($this->message(2), $this->lease());
    }

    public function testAnInvitationWorksOnceAndInTime(): void
    {
        [$good, $old, $open] = [$this->invitation(1, 60), $this->invitation(2, 60), $this->invitation(3, 60)];

        foreach ([$good, $old, $open] as $invitation) {
            $this->storage()->addInvitation($invitation);
        }

        $take = fn (InvitationRecord $invitation, int $at): InvitationRecord|null => $this->storage()->atomically(
            $this->chat(),
            fn (): InvitationRecord|null => $this->storage()->takeInvitation($invitation->hash, $this->moment($at)),
        );

        self::assertEquals($good, $take($good, 59));
        self::assertNull($take($good, 59));
        self::assertNull($take($old, 60), 'its time has passed');
        self::assertNull($take($this->invitation(4, 60), 0));

        try {
            $this->storage()->atomically($this->chat(), function () use ($open): never {
                self::assertNotNull($this->storage()->takeInvitation($open->hash, $this->now()));

                throw new DomainException('stop');
            });
        } catch (DomainException) {
        }

        self::assertNotNull($take($open, 0), 'the work was rolled back, and the link works');
    }

    /**
     * Four people open one link at the same moment, each in a chat of their own: no lock of a chat helps here.
     */
    public function testOneInvitationIsForOne(): void
    {
        for ($id = 1; $id <= 10; ++$id) {
            $this->storage()->addInvitation($this->invitation($id, 60));
        }

        $taken = implode('', $this->inFourProcesses(function (float $begin): string {
            $storage = $this->storageOfAnotherProcess();
            $chat = $this->chat((string) getmypid());
            $this->sleepUntil($begin);
            $taken = '';

            for ($id = 1; $id <= 10; ++$id) {
                $taken .= $storage->atomically($chat, function () use ($storage, $id): string {
                    $invitation = $storage->takeInvitation($this->invitation($id, 60)->hash, $this->now());
                    usleep(500);

                    return $invitation === null ? '' : '+';
                });
            }

            return $taken;
        }));

        self::assertSame(str_repeat('+', 10), $taken);
    }

    public function testOldDialogsAreForgotten(): void
    {
        $over = $this->dialog(1, state: null, result: '{}');
        $active = $this->dialog(2);
        $this->save($over);
        $this->save($active);
        $ofActive = new MessageRecord('of2', $this->chat(), $active->id, 1, 'x', '{}', '{}', $this->now());
        $this->addMessages($this->message(1), $ofActive);
        $this->outbox()->addSent($this->message(1)->id, '100', $this->now());
        $this->remember($this->chat(), 'e');
        $this->storage()->addInvitation($this->invitation(1, 60));

        // the dialog was asked for the last time in an hour
        $this->cleaner()->forget($this->moment(3600));
        self::assertNotNull($this->storage()->findDialog($over->id));
        self::assertTrue($this->remember($this->chat(), 'e'), 'the event was older');

        $this->cleaner()->forget($this->moment(3601));
        self::assertNull($this->storage()->findDialog($over->id));
        self::assertNull($this->storage()->findMessage($this->message(1)->id));
        self::assertNull($this->storage()->findSent($this->chat(), '100'));
        self::assertNotNull($this->storage()->findDialog($active->id), 'it goes on');
        self::assertNotNull($this->storage()->findMessage('of2'));
    }

    public function testAPersonIsForgotten(): void
    {
        $dialogs = [
            1 => $this->dialog(1, person: 'Ann', user: '5'),
            2 => $this->dialog(2, chat: $this->chat('8'), person: 'Ann'),
            3 => $this->dialog(3, chat: $this->chat('7', 'whatsapp'), person: 'Ann'),
            4 => $this->dialog(4, person: 'Bob'),
            5 => $this->dialog(5, chat: $this->chat('8', 'whatsapp'), person: 'Bob', user: '5'),
        ];

        foreach ([
            [fn () => $this->cleaner()->forgetChat($this->chat()), [2, 3, 5]],
            [fn () => $this->cleaner()->forgetPerson('telegram', 'Ann'), [3, 4, 5]],
            [fn () => $this->cleaner()->forgetUser('5'), [2, 3, 4]],
        ] as [$forget, $left]) {
            array_map($this->save(...), $dialogs);
            $forget();
            self::assertSame($left, array_keys(array_filter(
                $dialogs,
                fn (DialogRecord $dialog): bool => $this->storage()->findDialog($dialog->id) !== null,
            )));
        }
    }

    /**
     * Four senders at once: every message is taken by one of them, and in the order of its chat.
     */
    public function testSendersDoNotTakeOneMessage(): void
    {
        for ($id = 1; $id <= 40; ++$id) {
            $this->addMessages($this->message($id, chat: $this->chat((string) ($id % 5))));
        }

        $taken = explode("\n", trim(implode('', $this->inFourProcesses($this->takeMessages(...)))));
        sort($taken);
        $ids = array_map(static fn (string $line): string => substr($line, 18), $taken);
        self::assertCount(40, $ids);
        self::assertCount(40, array_unique($ids), 'none is taken twice');

        for ($chat = 1; $chat <= 5; ++$chat) {
            $expected = array_map(fn (int $id): string => $this->message($id)->id, range($chat, 40, 5));
            self::assertSame($expected, array_values(array_intersect($ids, $expected)), 'the order of the chat is kept');
        }
    }

    /**
     * Four new people come at the same moment. They share only tables, and nobody must wait for somebody who waits for
     * him: MySQL with its default isolation level finds deadlocks here.
     */
    public function testNewChatsDoNotDisturbEachOther(): void
    {
        $this->inFourProcesses(function (float $begin): string {
            $storage = $this->storageOfAnotherProcess();
            $process = (int) getmypid();
            $this->sleepUntil($begin);

            for ($talk = 1; $talk <= 20; ++$talk) {
                // the ids do not meet those of other processes
                $id = $process * 1000 + 2 * $talk;
                $chat = $this->chat($talk . ' ' . $process);
                $storage->atomically($chat, function () use ($storage, $id, $chat): void {
                    $storage->remember($chat, 'event', $this->now());

                    foreach ([$id, $id + 1] as $dialog) {
                        $storage->saveDialog($this->dialog($dialog, chat: $chat));
                        $storage->addMessage($this->message($dialog, chat: $chat));
                        usleep(500);
                    }
                });
            }

            return '';
        });

        for ($count = 0; ($message = $this->lease()) !== null; ++$count) {
            $this->outbox()->finish($message->id, null, $this->now());
        }

        self::assertSame(160, $count);
    }

    private function invitation(int $id, int $seconds): InvitationRecord
    {
        return new InvitationRecord(hash('sha256', (string) $id), 'pizza', '{"pizza":7}', $this->moment($seconds));
    }

    private function takeMessages(float $begin): string
    {
        $outbox = $this->outboxOfAnotherProcess();
        $this->sleepUntil($begin);
        $taken = '';

        for ($empty = 0; $empty < 100;) {
            $message = $outbox->lease($this->now(), $this->moment(60), null);

            if ($message === null) {
                // the rest is in the hands of others
                ++$empty;
                usleep(1000);

                continue;
            }

            $taken .= sprintf("%17.6f %s\n", microtime(true), $message->id);
            usleep(500);
            $outbox->finish($message->id, null, $this->now());
        }

        return $taken;
    }

    /**
     * @param Closure(float): string $work gets the time to begin at
     *
     * @return list<string> what each has given
     */
    private function inFourProcesses(Closure $work): array
    {
        if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
            self::markTestSkipped('What happens at one moment is checked by processes: ext-pcntl and ext-posix are needed.');
        }

        $begin = microtime(true) + 0.3;
        $children = [];
        $reports = [];

        for ($process = 0; $process < 4; ++$process) {
            $file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
            $id = pcntl_fork();

            if ($id === 0) {
                try {
                    file_put_contents($file, 'done:' . $work($begin));
                } catch (Throwable $exception) {
                    file_put_contents($file, $exception::class . ': ' . $exception->getMessage());
                }

                // no destructor may run: they would close the connection of the parent
                posix_kill((int) getmypid(), SIGKILL);
            }

            $children[$id] = $file;
        }

        foreach ($children as $id => $file) {
            pcntl_waitpid($id, $status);
            $report = (string) file_get_contents($file);
            unlink($file);
            self::assertStringStartsWith('done:', $report);
            $reports[] = substr($report, 5);
        }

        return $reports;
    }

    private function sleepUntil(float $moment): void
    {
        usleep((int) max(0, ($moment - microtime(true)) * 1_000_000));
    }

    private function handleEvents(int $count, float $begin): void
    {
        $storage = $this->storageOfAnotherProcess();
        $this->sleepUntil($begin);

        for ($event = 0; $event < $count; ++$event) {
            $storage->atomically($this->chat(), function () use ($storage, $event): void {
                if (!$storage->remember($this->chat(), 'event ' . $event, $this->now())) {
                    return;
                }

                $this->addOne($storage);
            });
            $storage->atomically($this->chat(), fn () => $this->addOne($storage));
        }
    }

    private function addOne(StorageInterface $storage): void
    {
        $number = $storage->findDialog($this->dialog(1)->id)->number ?? 0;
        usleep(500);
        $storage->saveDialog($this->dialog(1, number: $number + 1));
    }

    private function chat(string $address = '7', string $channel = 'telegram'): Chat
    {
        return new Chat($channel, $address);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@1767225600');
    }

    private function dialog(
        int $id,
        Chat|null $chat = null,
        string|null $person = null,
        int $number = 1,
        string|null $state = '{}',
        string|null $result = null,
        DateTimeImmutable|null $remindAt = null,
        int $reminders = 0,
        int $undelivered = 0,
        string|null $user = null,
        string|null $waiting = null,
        string|null $language = null,
    ): DialogRecord {
        return new DialogRecord(
            md5('dialog ' . $id),
            $chat ?? $this->chat(),
            $person,
            'pizza',
            $number,
            $state,
            $result,
            $this->now(),
            $this->now()->modify('+1 hour'),
            $remindAt,
            $reminders,
            $undelivered,
            $user,
            $waiting,
            $language,
        );
    }

    /**
     * @param list<string> $sentIds
     */
    private function message(
        int $id,
        string $content = '{}',
        Chat|null $chat = null,
        int $number = 1,
        string|null $replyTo = null,
        array $sentIds = [],
        DateTimeImmutable|null $finishedAt = null,
    ): MessageRecord {
        return new MessageRecord(
            substr(md5('message ' . $id), 0, 24),
            $chat ?? $this->chat(),
            $this->dialog(1)->id,
            $number,
            'pizza.size',
            $content,
            $content,
            $this->now(),
            $replyTo,
            $sentIds,
            $finishedAt,
        );
    }

    private function addMessages(MessageRecord ...$messages): void
    {
        foreach ($messages as $message) {
            $this->storage()->atomically($message->chat, fn () => $this->storage()->addMessage($message));
        }
    }

    /**
     * For a minute.
     */
    private function lease(int $at = 0, Chat|null $chat = null): MessageRecord|null
    {
        return $this->outbox()->lease($this->moment($at), $this->moment($at + 60), $chat);
    }

    private function leaseEdit(int $at = 0, Chat|null $chat = null): EditRecord|null
    {
        return $this->outbox()->leaseEdit($this->moment($at), $this->moment($at + 60), $chat);
    }

    private function moment(int $seconds): DateTimeImmutable
    {
        return $this->now()->modify('+' . $seconds . ' seconds');
    }

    private function save(DialogRecord $dialog): void
    {
        $this->storage()->atomically($dialog->chat, fn () => $this->storage()->saveDialog($dialog));
    }

    private function remember(Chat $chat, string $id): bool
    {
        return $this->storage()->atomically($chat, fn (): bool => $this->storage()->remember($chat, $id, $this->now()));
    }

    /**
     * @return list<int>
     */
    private function active(): array
    {
        $numbers = [];

        foreach ($this->storage()->findActive($this->chat()) as $dialog) {
            foreach ([1, 2, 3, 4, 5] as $number) {
                if ($this->dialog($number)->id === $dialog->id) {
                    $numbers[] = $number;
                }
            }
        }

        return $numbers;
    }
}
