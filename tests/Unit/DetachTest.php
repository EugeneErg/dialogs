<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Detach\Decided;
use EugeneErg\Dialogs\Tests\Support\Detach\Detachments;
use EugeneErg\Dialogs\Tests\Support\Detach\DetachScenario;
use EugeneErg\Dialogs\Tests\Support\Detach\DetachStart;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const SIGKILL;

/**
 * "Your Telegram will be detached in 7 days. Is it not you?" goes to all the channels of a user. The hardest of what
 * dialogs are for: time, events and several channels at once.
 *
 * @internal
 */
final class DetachTest extends TestCase
{
    private const array CHANNELS = ['telegram', 'whatsapp', 'sms'];

    private string $file;

    private TestStorageInterface $storage;

    private Detachments $detachments;

    private MovingClock $clock;

    /**
     * @var array<string, FakeChannel>
     */
    private array $channels;

    /**
     * What the application remembers of a detachment.
     *
     * @var list<string>
     */
    private array $dialogs = [];

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->detachments = new Detachments($this->storage->pdo());
        $this->detachments->createTable();
        $this->clock = new MovingClock();
        $this->channels = ['telegram' => new FakeChannel(), 'whatsapp' => new FakeChannel(), 'sms' => FakeChannel::poor()];
        $this->detachments->ask(1);

        foreach (self::CHANNELS as $channel) {
            $this->dialogs[] = $this->engine()
                ->start(new Chat($channel, '7'), new DetachStart(1, 'telegram @ann'), user: '5')->dialogId ?? '';
        }

        $this->outbox()->deliver();
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function oneAnswerIsEnough(): void
    {
        $this->assertEquals(new Decided(1, false), $this->press('whatsapp', 0)->result);

        $this->assertSame(['decision' => 'kept', 'decisions' => 1], $this->detachments->find(1));

        foreach (self::CHANNELS as $channel) {
            $this->assertSame('It stays with you', $this->channels[$channel]->texts()[1] ?? null, $channel);
        }

        $this->assertCount(1, $this->channels['telegram']->edited, 'its buttons are gone');
        $this->assertSame([], $this->channels['telegram']->edited[0][1]->buttons);
        $this->assertStringContainsString('✓ It is not me, keep it', $this->channels['whatsapp']->edited[0][1]->plain());
        $this->clock->move('+1 month');
        $this->assertSame([], $this->engine()->tick()->outcomes);
    }

    #[Test]
    public function aSmsIsAnAnswerToo(): void
    {
        $this->assertStringContainsString("1. It is not me, keep it\n2. It is me", $this->channels['sms']->texts()[0]);
        $message = new Incoming(new Chat('sms', '7'), 'e', '7', $this->clock->now(), [new Text('2')]);
        $this->after($this->engine()->receive($message));

        $this->assertSame('detached', $this->detachments->find(1)['decision']);
        $this->assertSame('It is detached', $this->channels['telegram']->texts()[1] ?? null);
    }

    #[Test]
    public function silenceOfAWeekIsAnAnswer(): void
    {
        $this->clock->move('+6 days +23 hours');
        $this->assertSame([], $this->engine()->tick()->outcomes);
        $this->clock->move('+1 hour');

        $this->assertCount(3, $this->engine()->tick()->outcomes, 'each channel has heard the silence');
        $this->assertSame(['decision' => 'detached', 'decisions' => 1], $this->detachments->find(1));
    }

    /**
     * The process has died before it has told the other channels: they find it out themselves.
     */
    #[Test]
    public function aLateAnswerHearsWhatWasDecided(): void
    {
        $this->press('telegram', 1, tell: false);

        $this->assertEquals(new Decided(1, true), $this->press('whatsapp', 0, tell: false)->result);
        $this->assertSame(['decision' => 'detached', 'decisions' => 1], $this->detachments->find(1));
    }

    /**
     * Two answers at one moment, "keep" and "detach".
     */
    #[Test]
    public function twoAnswersAtOnce(): void
    {
        $begin = microtime(true) + 0.3;
        $children = [];

        foreach (['telegram' => 0, 'whatsapp' => 1] as $channel => $button) {
            $mark = $this->channels[$channel]->sent[0][1]->buttons[$button]->mark;
            $parent = [$this->storage, $this->detachments];
            $child = pcntl_fork();

            if ($child === 0) {
                try {
                    $this->storage = Storages::connect($this->file);
                    $this->detachments = new Detachments($this->storage->pdo());
                    usleep((int) max(0, ($begin - microtime(true)) * 1_000_000));
                    $this->engine()->receive(new Incoming(new Chat($channel, '7'), 'e', '7', $this->clock->now(), button: $mark));
                } finally {
                    // no destructor may run: they would close the connection of the parent
                    posix_kill((int) getmypid(), SIGKILL);
                }
            }

            [$this->storage, $this->detachments] = $parent;
            $children[] = $child;
        }

        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }

        $found = $this->detachments->find(1);
        $this->assertSame(1, $found['decisions']);
        $words = $found['decision'] === 'kept' ? 'It stays with you' : 'It is detached';
        $this->outbox()->deliver();
        $this->assertSame($words, $this->channels['telegram']->texts()[1] ?? null);
        $this->assertSame($words, $this->channels['whatsapp']->texts()[1] ?? null, 'both hear the same');
    }

    private function press(string $channel, int $button, bool $tell = true): Outcome
    {
        $outcome = $this->engine()->receive(new Incoming(
            new Chat($channel, '7'),
            'event ' . ++$this->events,
            '7',
            $this->clock->now(),
            button: $this->channels[$channel]->sent[0][1]->buttons[$button]->mark,
        ));

        if ($tell) {
            $this->after($outcome);
        }

        return $outcome;
    }

    /**
     * After the transaction, not in the listener: each signal locks a chat of its own, and two answers at once would wait
     * for each other for ever.
     */
    private function after(Outcome $outcome): void
    {
        if ($outcome->status === OutcomeStatus::Finished && $outcome->result instanceof Decided) {
            foreach ($this->dialogs as $dialog) {
                $this->engine()->signal($dialog, $outcome->result);
            }
        }

        $this->outbox()->deliver();
    }

    private function engine(): Engine
    {
        return new Engine(
            new Scenarios([DetachScenario::class], fn (): object => new DetachScenario($this->detachments)),
            $this->storage,
            $this->clock,
        );
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->engine(), $this->storage, $this->channels, $this->clock);
    }
}
