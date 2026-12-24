<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use DateTimeImmutable;
use DomainException;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Throwable;

use function function_exists;

use const SIGKILL;

/**
 * The promises of StorageInterface, for a PHPUnit test of any implementation. Every test begins with empty tables.
 */
trait StoragePromises
{
    abstract protected function storage(): StorageInterface;

    /**
     * Of the same tables, by a connection of its own: it is called in another process, where the connection of storage()
     * must not be touched.
     */
    abstract protected function storageOfAnotherProcess(): StorageInterface;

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
            $this->dialog(2, person: 'Ann'),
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
        $changed = $this->dialog(1, state: '["changed"]', number: 2);
        $this->save($changed);

        self::assertEquals([$changed], $this->storage()->findActive($this->chat()));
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

    public function testAMessageIsGivenAsItWasSaved(): void
    {
        $this->save($this->dialog(1));
        $messages = [$this->message(1), $this->message(2, '{"text":"' . "\u{44F}" . '\\n","options":[]}')];

        foreach ($messages as $message) {
            $this->storage()->atomically($message->chat, fn () => $this->storage()->addMessage($message));
        }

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
        if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
            self::markTestSkipped('The lock of a chat is checked by processes: ext-pcntl and ext-posix are needed.');
        }

        $events = 30;
        $this->save($this->dialog(1, number: 0));
        $begin = microtime(true) + 0.3;
        $children = [];

        for ($process = 0; $process < 4; ++$process) {
            $report = (string) tempnam(sys_get_temp_dir(), 'dialogs');
            $id = pcntl_fork();

            if ($id === 0) {
                try {
                    $this->handleEvents($events, $begin);
                    file_put_contents($report, 'done');
                } catch (Throwable $exception) {
                    file_put_contents($report, $exception::class . ': ' . $exception->getMessage());
                }

                // no destructor may run: they would close the connection of the parent
                posix_kill((int) getmypid(), SIGKILL);
            }

            $children[$id] = $report;
        }

        foreach ($children as $id => $report) {
            pcntl_waitpid($id, $status);
            $text = (string) file_get_contents($report);
            unlink($report);
            self::assertSame('done', $text);
        }

        self::assertSame($events + 4 * $events, $this->storageOfAnotherProcess()->findDialog($this->dialog(1)->id)?->number);
    }

    private function handleEvents(int $count, float $begin): void
    {
        $storage = $this->storageOfAnotherProcess();
        usleep((int) max(0, ($begin - microtime(true)) * 1_000_000));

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
        );
    }

    private function message(int $id, string $content = '{}'): MessageRecord
    {
        return new MessageRecord(
            substr(md5('message ' . $id), 0, 24),
            $this->chat(),
            $this->dialog(1)->id,
            1,
            'pizza.size',
            $content,
            $this->now(),
        );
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
