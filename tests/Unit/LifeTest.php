<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use DomainException;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Closed;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\Booking\AskDay;
use EugeneErg\Dialogs\Tests\Support\Booking\AskPhone;
use EugeneErg\Dialogs\Tests\Support\Booking\AskTime;
use EugeneErg\Dialogs\Tests\Support\Booking\Booked;
use EugeneErg\Dialogs\Tests\Support\Booking\BookingScenario;
use EugeneErg\Dialogs\Tests\Support\Booking\BookingStart;
use EugeneErg\Dialogs\Tests\Support\Booking\Day;
use EugeneErg\Dialogs\Tests\Support\Booking\Missed;
use EugeneErg\Dialogs\Tests\Support\Booking\PhoneScenario;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;

use const SIGKILL;

/**
 * What happens when a person is silent, cannot be reached, or changes their mind.
 *
 * @internal
 */
final class LifeTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private FakeChannel $channel;

    private Engine $engine;

    /**
     * @var list<Closed>
     */
    private array $closed = [];

    /**
     * @var (Closure(): void)|null
     */
    private Closure|null $onClosed = null;

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->channel = new FakeChannel();
        $listener = new class(function (Closed $dialog): void {
            ($this->onClosed ?? static fn () => null)();
            $this->closed[] = $dialog;
        }) implements ListenerInterface {
            /**
             * @param Closure(Closed): void $listen
             */
            public function __construct(private readonly Closure $listen)
            {
            }

            public function closed(Closed $dialog): void
            {
                ($this->listen)($dialog);
            }
        };
        $this->engine = new Engine(
            new Scenarios([BookingScenario::class, PhoneScenario::class, PizzaScenario::class]),
            $this->storage,
            $this->clock,
            listener: $listener,
        );
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function silenceIsHeardInItsTime(): void
    {
        $this->bookTill(AskTime::class);
        $this->assertTicks([], '+59 minutes');
        $this->assertTicks([OutcomeStatus::Asked], '+1 minute');
        $this->assertSame("Are you here?\n\nWhat time shall we wait for you?", $this->last()->plain());
        $this->assertTicks([], '+119 minutes');
        $this->assertTicks([OutcomeStatus::Finished], '+1 minute');
        $this->assertTicks([], '+1 month');
        $this->assertClosed(CloseReason::Finished, new Missed('silent'));
    }

    #[Test]
    public function anAnswerAtTheLastMomentStopsTheReminder(): void
    {
        $this->bookTill(AskTime::class);
        $this->clock->move('+59 minutes');
        $this->say('18:00');

        $this->assertTicks([], '+1 day');
    }

    /**
     * Each answer that is not understood begins the silence anew.
     */
    #[Test]
    public function anyWordBeginsTheCountAnew(): void
    {
        $this->engine->start($this->chat(), new PizzaStart(7), 'Ann');
        $this->outbox()->deliver();
        $this->clock->move('+59 minutes');
        $this->say('any');

        $this->assertTicks([], '+59 minutes');
        $this->assertTicks([OutcomeStatus::Asked], '+1 minute');
    }

    /**
     * We were down for a day: "are you here?" and "you are late" must not come together.
     */
    #[Test]
    public function afterOurSilenceThePersonHasTheirTime(): void
    {
        $this->bookTill(AskTime::class);
        $this->assertTicks([OutcomeStatus::Asked], '+1 day');
        $this->assertTicks([], '+119 minutes');
        $this->assertTicks([OutcomeStatus::Finished], '+1 minute');
    }

    /**
     * The network was down for a day: the person has not been silent, they have seen nothing.
     */
    #[Test]
    public function silenceBeginsWhenTheQuestionComes(): void
    {
        $this->bookTill(AskDay::class);
        $this->channel->trouble = static fn (): never => throw new DomainException('no network');
        $this->press(0);
        $this->assertTicks([], '+3 hours');
        $this->channel->trouble = null;
        $this->clock->move('+1 minute');
        $this->assertSame(1, $this->outbox()->deliver()->sent);

        $this->assertTicks([], '+59 minutes');
        $this->assertTicks([OutcomeStatus::Asked], '+1 minute');
    }

    #[Test]
    public function aBrokenDialogDoesNotStopTheClock(): void
    {
        foreach (['1', '2', '3'] as $address) {
            $this->engine->start(new Chat('fake', $address), new PizzaStart(7));
        }

        $this->outbox()->deliver();
        $this->clock->move('+1 hour');
        $this->assertCount(3, $this->engine->tick()->outcomes);
        $this->outbox()->deliver();
        $this->clock->move('+1 day');
        $failures = 0;
        $this->onClosed = static function () use (&$failures): void {
            ++$failures === 1 ? throw new DomainException('the first is broken') : null;
        };
        $tick = $this->engine->tick();

        $this->assertCount(2, $tick->outcomes);
        $this->assertCount(1, $tick->exceptions);
        $this->assertSame([], $this->engine->tick()->outcomes);
        $this->assertTicks([OutcomeStatus::Finished], '+1 minute');
    }

    /**
     * Four clocks at once: nobody is reminded twice.
     */
    #[Test]
    public function clocksDoNotRemindTwice(): void
    {
        $dialogs = [];

        for ($address = 1; $address <= 20; ++$address) {
            $dialogs[] = $this->engine->start(new Chat('fake', (string) $address), new PizzaStart(7))->dialogId ?? '';
        }

        $this->outbox()->deliver();
        $this->clock->move('+1 hour');
        $begin = microtime(true) + 0.3;
        $children = [];

        while (count($children) < 4) {
            $child = pcntl_fork();

            if ($child === 0) {
                try {
                    $storage = Storages::connect($this->file);
                    usleep((int) max(0, ($begin - microtime(true)) * 1_000_000));
                    (new Engine(new Scenarios([PizzaScenario::class]), $storage, $this->clock))->tick();
                } finally {
                    // no destructor may run: they would close the connection of the parent
                    posix_kill((int) getmypid(), SIGKILL);
                }
            }

            $children[] = $child;
        }

        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }

        foreach ($dialogs as $dialog) {
            $this->assertCount(2, $this->storage->findQuestion($dialog, 1), 'the question and one reminder');
            $this->assertSame(1, $this->storage->findDialog($dialog)?->reminders);
        }
    }

    #[Test]
    public function aScenarioHearsThatItsQuestionHasNotCome(): void
    {
        $this->bookTill(AskDay::class);
        $this->channel->trouble = static fn () => new Rejected(Reason::Blocked);
        $this->press(0);

        $this->assertClosed(CloseReason::Finished, new Missed('blocked'));
        $this->assertTicks([], '+1 day');
    }

    #[Test]
    public function aScenarioMaySayItInAnotherWay(): void
    {
        $this->bookTill(AskDay::class);
        $this->channel->trouble = static fn (Chat $chat, Outgoing $message) => $message->plain() === 'Time?'
            ? null
            : new Rejected(Reason::Invalid);
        $this->press(0);

        $this->assertSame('Time?', $this->last()->plain());
        $this->assertSame([], $this->closed);
        $this->assertEquals(new AskPhone(), $this->say('18:00')->step);
    }

    /**
     * It asks again and again of one who is not there.
     */
    #[Test]
    public function aScenarioDoesNotAskForever(): void
    {
        $this->bookTill(AskDay::class);
        $asked = 0;
        $this->channel->trouble = static function () use (&$asked): Rejected {
            return ++$asked > 20 ? throw new DomainException('forever') : new Rejected(Reason::Invalid);
        };
        $this->press(0);

        $this->assertSame(6, $asked, 'four questions, the acknowledgement of the press and the edit of the first question');
        $this->assertClosed(CloseReason::Undelivered, null);
    }

    #[Test]
    public function withoutAMethodTheDialogIsClosed(): void
    {
        $this->channel->trouble = static fn () => new Rejected(Reason::Blocked);
        $this->engine->start($this->chat(), new BookingStart(), 'Ann');
        $delivery = $this->outbox()->deliver();

        $this->assertCount(1, $delivery->rejected);
        $this->assertClosed(CloseReason::Undelivered, null);
        $this->channel->trouble = null;
        $this->assertSame(OutcomeStatus::Ignored, $this->say('Today')->status);
    }

    /**
     * The scenario of the phone has nothing to say to it, the one that has called it has.
     */
    #[Test]
    public function theOuterScenarioGoesOnWithoutTheInner(): void
    {
        $this->bookTill(AskTime::class);
        $this->channel->trouble = static fn (Chat $chat, Outgoing $message) => $message->plain() === 'What is your phone?'
            ? new Rejected(Reason::Blocked)
            : null;
        $this->say('18:00');

        $this->assertClosed(CloseReason::Finished, new Booked(Day::Today, '18:00', null));
        $this->assertSame('We are waiting for you', $this->last()->plain());
    }

    /**
     * While the scenario hears of the failure, it fails itself: it will hear of it once more.
     */
    #[Test]
    public function aFailureOfAScenarioDoesNotHideAFailureOfDelivery(): void
    {
        $this->channel->trouble = static fn () => new Rejected(Reason::Blocked);
        $this->onClosed = static fn (): never => throw new DomainException('the database');
        $this->engine->start($this->chat(), new BookingStart(), 'Ann');
        $delivery = $this->outbox()->deliver();
        $this->assertCount(1, $delivery->exceptions);
        $this->assertSame([], $delivery->rejected);

        $this->onClosed = null;
        $this->clock->move('+1 minute');
        $this->assertCount(1, $this->outbox()->deliver()->rejected);
        $this->assertClosed(CloseReason::Undelivered, null);
    }

    #[Test]
    public function aPassedQuestionThatHasNotComeIsNothing(): void
    {
        $this->bookTill(AskDay::class);
        $until = $this->clock->now()->modify('+1 minute');
        $this->channel->trouble = static fn () => new Later($until);
        $this->press(0);
        // answered by what they remember, before the question has come
        $this->say('18:00');
        $this->clock->move('+1 minute');
        $this->channel->trouble = static fn (Chat $chat, Outgoing $message) => $message->plain() === 'What is your phone?'
            ? null
            : new Rejected(Reason::Blocked);
        $this->outbox()->deliver();

        $this->assertSame([], $this->closed);
        $this->assertSame('What is your phone?', $this->last()->plain());
    }

    #[Test]
    public function anOldButtonIsAnAnswerWhenTheScenarioLets(): void
    {
        $this->bookTill(AskDay::class);
        $day = $this->last();
        $this->press(0);
        $outcome = $this->press(1, $day);

        $this->assertEquals(new AskTime(Day::Tomorrow), $outcome->step);
        $this->say('18:00');
        $this->assertSame(OutcomeStatus::Stale, $this->press(0, $day)->status, 'the step of the phone lets nothing');
    }

    #[Test]
    public function aReplyInWordsGoesBackToTheQuestion(): void
    {
        $this->bookTill(AskDay::class);
        $this->press(0);

        $this->assertEquals(new AskTime(Day::Tomorrow), $this->say('tomorrow', replyTo: 'out-1')->step);
        $this->assertEquals(new AskDay(), $this->say('not sure', replyTo: 'out-1')->step);
        $this->assertSame('What day?', $this->last()->plain());
    }

    /**
     * What the engine does, a talk does too.
     */
    #[Test]
    public function aTalkGoesTheSameWay(): void
    {
        $talk = static fn (): Talk => Talk::with(new BookingScenario(), new PhoneScenario())->start(new BookingStart());

        $talk()->undelivered()->assertClosed(CloseReason::Undelivered);
        $talk()->press(Day::Today)->undelivered(Reason::Invalid)->assertAsked(new AskTime(Day::Today, true))
            ->answerPassed(new AskDay(), Day::Tomorrow)->assertAsked(new AskTime(Day::Tomorrow))
            ->answerPassed(new AskDay(), 'not sure')->assertAsked(new AskDay());
        $talk()->press(Day::Today)->say('18:00')
            ->answerPassed(new AskDay(), Day::Tomorrow)->assertAsked(new AskPhone())
            ->undelivered()->assertResult(new Booked(Day::Today, '18:00', null));
        $talk()->press(Day::Today)->wait('PT1H')->assertSaid('Are you here?')->wait('PT2H')->assertResult(new Missed('silent'));
    }

    /**
     * @param class-string<StepInterface> $step
     */
    private function bookTill(string $step): void
    {
        $this->engine->start($this->chat(), new BookingStart(), 'Ann');
        $this->outbox()->deliver();

        if ($step === AskTime::class) {
            $this->press(0);
        }
    }

    /**
     * @param list<OutcomeStatus> $expected
     */
    private function assertTicks(array $expected, string $after): void
    {
        $this->clock->move($after);
        $tick = $this->engine->tick();
        $this->outbox()->deliver();

        $this->assertSame([], $tick->exceptions);
        $this->assertSame($expected, array_map(static fn (Outcome $outcome): OutcomeStatus => $outcome->status, $tick->outcomes));
    }

    private function assertClosed(CloseReason $reason, ResultInterface|null $result): void
    {
        $this->assertCount(1, $this->closed);
        $this->assertSame($reason, $this->closed[0]->reason);
        $this->assertEquals($result, $this->closed[0]->result);
        $this->assertSame('booking', $this->closed[0]->scenario);
    }

    private function say(string $text, string|null $replyTo = null): Outcome
    {
        return $this->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            'Ann',
            $this->clock->now(),
            [new Text($text)],
            replyTo: $replyTo,
        ));
    }

    private function press(int $button, Outgoing|null $question = null): Outcome
    {
        return $this->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            'Ann',
            $this->clock->now(),
            button: ($question ?? $this->last())->buttons[$button]->mark,
        ));
    }

    private function receive(Incoming $message): Outcome
    {
        $outcome = $this->engine->receive($message);
        $this->outbox()->answer($message);

        return $outcome;
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->engine, $this->storage, ['fake' => $this->channel], $this->clock);
    }

    private function chat(): Chat
    {
        return new Chat('fake', '7');
    }

    private function last(): Outgoing
    {
        return $this->channel->sent[count($this->channel->sent) - 1][1];
    }
}
