<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use DomainException;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Closed;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Internal\Messages;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Storage\MessageRecord;
use EugeneErg\Dialogs\Tests\Support\Cancel\Cancelled;
use EugeneErg\Dialogs\Tests\Support\Cancel\CancelScenario;
use EugeneErg\Dialogs\Tests\Support\Cancel\CancelStart;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;
use EugeneErg\Dialogs\Tests\Support\Pizza\Ordered;
use EugeneErg\Dialogs\Tests\Support\Pizza\OrderPaid;
use EugeneErg\Dialogs\Tests\Support\Pizza\OutOfArea;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\Survey\AskWord;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyScenario;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyStart;
use EugeneErg\Dialogs\Tests\Support\Survey\Words;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use EugeneErg\Dialogs\Turn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const SIGKILL;

/**
 * The engine over a real database: SQLite, or the one of DIALOGS_DSN.
 *
 * @internal
 */
final class EngineTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private Chat $chat;

    private int $events = 0;

    /**
     * @var list<Closed>
     */
    private array $closed = [];

    /**
     * @var (Closure(string, Turn): void)|null
     */
    private Closure|null $spy = null;

    /**
     * @var (Closure(): void)|null
     */
    private Closure|null $onClosed = null;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->chat = new Chat('telegram', '7');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function anOrder(): void
    {
        $id = $this->start(new PizzaStart(7))->dialogId ?? '';
        $this->assertEquals(new AskAddress(7, Size::Big), $this->press(1)->step);
        $this->say('Main street, 1');

        $outcome = $this->engine()->signal($id, new OrderPaid(700));

        $this->assertSame(OutcomeStatus::Finished, $outcome->status);
        $this->assertEquals(new Ordered(700), $outcome->result);
        $this->assertEquals([new Closed($id, $this->chat, 'Ann', 'pizza', CloseReason::Finished, new Ordered(700))], $this->closed);
        $this->assertSame('Paid, we are cooking!', Messages::make($this->last()->content)->plain());
        $this->assertSame('pizza.ordered', $this->last()->name);
    }

    #[Test]
    public function anEventThatComesTwiceIsHandledOnce(): void
    {
        $this->start(new SurveyStart());
        $message = $this->message('one');

        $this->assertSame(OutcomeStatus::Asked, $this->engine()->receive($message)->status);
        $this->assertSame(OutcomeStatus::Duplicate, $this->engine()->receive($message)->status);
        $this->assertEquals(new Words(['one']), $this->say('stop')->result);
    }

    #[Test]
    public function aFailureChangesNothingAndTheEventMayComeAgain(): void
    {
        $this->start(new SurveyStart());
        $message = $this->message('one');
        $said = $this->last();
        $this->spy = static fn (): never => throw new DomainException('no money');

        try {
            $this->engine()->receive($message);
            $this->fail('The messenger must know of the failure.');
        } catch (DomainException) {
            $this->assertEquals($said, $this->last());
        }

        $this->spy = null;
        $this->assertEquals(new AskWord(['one']), $this->engine()->receive($message)->step);
    }

    #[Test]
    public function anEventThatAlwaysFailsDoesNotHoldTheChat(): void
    {
        $this->start(new SurveyStart());
        $message = $this->message('bad');
        $this->spy = static fn (string $word) => $word === 'bad' ? throw new DomainException('bad') : null;

        foreach ([1, 2] as $attempt) {
            try {
                $this->engine()->receive($message);
                $this->fail("The attempt {$attempt} must fail.");
            } catch (DomainException) {
            }
        }

        $outcome = $this->engine()->receive($message);
        $this->assertSame(OutcomeStatus::Failed, $outcome->status);
        $this->assertSame('bad', $outcome->exception?->getMessage());
        $this->assertSame(OutcomeStatus::Duplicate, $this->engine()->receive($message)->status);
        $this->assertEquals(new AskWord(['good']), $this->say('good')->step);
    }

    #[Test]
    public function aButtonOfAPassedQuestionDoesNothing(): void
    {
        $this->start(new PizzaStart(7));
        $size = $this->last();
        $this->press(1);

        $outcome = $this->press(0, $size);

        $this->assertSame(OutcomeStatus::Stale, $outcome->status);
        $this->say('The Moon');
        $this->assertCount(1, $this->closed);
        $this->assertSame(OutcomeStatus::Ignored, $this->press(0, $size)->status, 'the dialog is over');
    }

    /**
     * The question was repeated: the person sees two copies of it, and both must work.
     */
    #[Test]
    public function aButtonOfTheFirstCopyOfAQuestionWorks(): void
    {
        $this->start(new PizzaStart(7));
        $first = $this->last();
        $this->assertEquals(new AskSize(7), $this->say('any')->step);
        $this->assertNotEquals($first->id, $this->last()->id);

        $this->assertEquals(new AskAddress(7, Size::Small), $this->press(0, $first)->step);
    }

    /**
     * A new version of the scenario may put the answers in another order: what the person has seen counts.
     */
    #[Test]
    public function aButtonMeansWhatWasWrittenOnIt(): void
    {
        $this->start(new PizzaStart(7));
        $real = $this->last();
        $this->storage->addMessage(new MessageRecord(
            $id = str_repeat('a', 24),
            $real->chat,
            $real->dialogId,
            $real->number,
            $real->name,
            $real->source,
            '{"spans":[{"text":"?"}],"options":[{"value":"40","label":"40 cm"},{"value":"50","label":"50 cm"}]}',
            $real->createdAt,
        ));

        $gone = $this->engine()->receive($this->message(null, $id . ':1'));
        $this->assertEquals(new AskSize(7), $gone->step, 'there is no such answer any more: the question is asked again');
        $this->assertEquals(new AskAddress(7, Size::Big), $this->engine()->receive($this->message(null, $id . ':0'))->step);
    }

    #[Test]
    #[DataProvider('provideAStrangeButtonIsIgnoredCases')]
    public function aStrangeButtonIsIgnored(string $button): void
    {
        $this->start(new PizzaStart(7));
        $button = str_replace('ID', $this->last()->id, $button);

        $this->assertSame(OutcomeStatus::Ignored, $this->engine()->receive($this->message(null, $button))->status);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAStrangeButtonIsIgnoredCases(): iterable
    {
        yield 'empty' => [''];

        yield 'not ours' => ['yes'];

        yield 'an unknown message' => [str_repeat('0', 24) . ':0'];

        yield 'an option there is not' => ['ID:2'];

        yield 'a negative option' => ['ID:-1'];

        yield 'a tail' => ["ID:0\n"];
    }

    #[Test]
    public function othersDoNotAnswerForAPerson(): void
    {
        $this->start(new PizzaStart(7));

        $this->assertSame(OutcomeStatus::Ignored, $this->say('40 cm', person: 'Bob')->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->press(1, person: 'Bob')->status);
        $elsewhere = new Incoming(new Chat('telegram', '8'), 'e', 'Ann', $this->clock->now(), button: $this->last()->id . ':1');
        $this->assertSame(OutcomeStatus::Ignored, $this->engine()->receive($elsewhere)->status, 'a mark of another chat');
        $this->assertSame(OutcomeStatus::Asked, $this->press(1)->status);
    }

    #[Test]
    public function aDialogOfAChatTakesAnybody(): void
    {
        $this->engine()->start($this->chat, new SurveyStart());
        $this->say('one', person: 'Bob');

        $this->assertEquals(new Words(['one']), $this->say('stop', person: 'Ann')->result);
    }

    #[Test]
    public function aForgottenDialogTakesNoTexts(): void
    {
        $this->start(new PizzaStart(7));
        $this->clock->move('+1 day');

        $this->assertSame(OutcomeStatus::Ignored, $this->say('40 cm')->status);
        $this->assertSame(OutcomeStatus::Asked, $this->press(1)->status, 'its button works');
    }

    /**
     * It is we who were down, the person has answered at once.
     */
    #[Test]
    public function anAnswerThatWasOnItsWayIsTaken(): void
    {
        $this->start(new PizzaStart(7));
        $this->clock->move('+1 minute');
        $message = $this->message('40 cm');
        $this->clock->move('+2 days');

        $this->assertEquals(new AskAddress(7, Size::Big), $this->engine()->receive($message)->step);
    }

    #[Test]
    public function aTextGoesToTheLastDialog(): void
    {
        $first = $this->start(new SurveyStart())->dialogId;
        $second = $this->start(new SurveyStart())->dialogId;

        $this->assertSame($second, $this->say('one')->dialogId);
        $this->assertSame($second, $this->say('stop')->dialogId);
        $this->assertSame($first, $this->say('two')->dialogId);
        $this->assertSame(OutcomeStatus::Finished, $this->say('stop')->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('three')->status);
    }

    #[Test]
    public function aSignalIsForItsDialogAndMoment(): void
    {
        $id = $this->start(new PizzaStart(7))->dialogId ?? '';
        $engine = $this->engine();

        $this->assertSame(OutcomeStatus::Ignored, $engine->signal('unknown', new OrderPaid(1))->status);
        $this->assertSame(OutcomeStatus::Ignored, $engine->signal($id, new OrderPaid(1), 'early')->status);
        $this->assertSame(OutcomeStatus::Duplicate, $engine->signal($id, new OrderPaid(1), 'early')->status);
        $this->press(1);
        $this->say('Main street');
        $this->assertSame(OutcomeStatus::Finished, $engine->signal($id, new OrderPaid(700), 'paid')->status);
        $this->assertSame(OutcomeStatus::Ignored, $engine->signal($id, new OrderPaid(700))->status);
        $this->assertCount(1, $this->closed);
    }

    #[Test]
    public function aListenerThatFailsKeepsTheDialogOpen(): void
    {
        $this->start(new PizzaStart(7));
        $this->press(1);
        $this->onClosed = static fn (): never => throw new DomainException('the row is not written');
        $message = $this->message('The Moon');

        try {
            $this->engine()->receive($message);
            $this->fail('It must fail.');
        } catch (DomainException) {
        }

        $this->onClosed = null;
        $this->assertEquals(new OutOfArea('The Moon'), $this->engine()->receive($message)->result);
    }

    #[Test]
    public function aScenarioKnowsWhoWhereAndWhen(): void
    {
        $turns = [];
        $this->spy = static function (string $word, Turn $turn) use (&$turns): void {
            $turns[] = $turn;
        };
        $id = $this->start(new SurveyStart())->dialogId ?? '';
        $this->clock->move('+1 hour');
        $message = $this->message('one');
        $this->engine()->receive($message);

        $this->assertEquals([
            new Turn($id, $this->chat, 'Ann', $this->clock->now()->modify('-1 hour')),
            new Turn($id, $this->chat, 'Ann', $this->clock->now(), $message),
        ], $turns);
    }

    #[Test]
    public function aScenarioMayEndAtOnce(): void
    {
        $outcome = (new Engine(new Scenarios([CancelScenario::class]), $this->storage, $this->clock))
            ->start($this->chat, new CancelStart());

        $this->assertEquals(new Cancelled(), $outcome->result);
        $this->assertSame([], $this->storage->findActive($this->chat));
    }

    /**
     * Four processes: twenty messages come to all of them, and twenty more to each.
     */
    #[Test]
    public function processesLoseNothingAndRepeatNothing(): void
    {
        $this->start(new SurveyStart());
        $words = array_map(static fn (int $number): string => 'word ' . $number, range(1, 20));
        $begin = microtime(true) + 0.3;
        $children = [];

        for ($process = 1; $process <= 4; ++$process) {
            $children[] = $this->fork(function () use ($words, $process, $begin): void {
                $this->storage = Storages::connect($this->file);
                usleep((int) max(0, ($begin - microtime(true)) * 1_000_000));

                foreach ($words as $word) {
                    foreach ([$word, $word . ' of ' . $process] as $text) {
                        $this->engine()->receive(new Incoming($this->chat, $text, 'Ann', $this->clock->now(), [new Text($text)]));
                    }
                }
            });
        }

        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }

        $result = $this->say('stop')->result;
        $this->assertInstanceOf(Words::class, $result);
        $expected = $words;

        foreach ($words as $word) {
            array_push($expected, $word . ' of 1', $word . ' of 2', $word . ' of 3', $word . ' of 4');
        }

        $this->assertCount(100, $result->words);
        $this->assertEqualsCanonicalizing($expected, $result->words);
    }

    /**
     * The worst moment: all is done, and nothing is committed.
     */
    #[Test]
    public function aProcessKilledInTheMiddleLeavesNoTrace(): void
    {
        $this->start(new PizzaStart(7));
        $this->press(1);
        $message = $this->message('The Moon');
        $child = $this->fork(function () use ($message): void {
            $this->storage = Storages::connect($this->file);
            $this->onClosed = static function (): void {
                posix_kill((int) getmypid(), SIGKILL);
            };
            $this->engine()->receive($message);
        });
        pcntl_waitpid($child, $status);

        $this->assertNotSame([], $this->storage->findActive($this->chat));
        $this->assertEquals(new OutOfArea('The Moon'), $this->engine()->receive($message)->result);
    }

    /**
     * @param Closure(): void $work
     */
    private function fork(Closure $work): int
    {
        // while it is held here, the child cannot close the connection of the parent
        $parent = $this->storage;
        $id = pcntl_fork();

        if ($id === 0) {
            try {
                $work();
            } finally {
                // no destructor may run: they would close the connection of the parent
                posix_kill((int) getmypid(), SIGKILL);
            }
        }

        $this->storage = $parent;

        return $id;
    }

    private function engine(): Engine
    {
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

        return new Engine(
            new Scenarios(
                [PizzaScenario::class, SurveyScenario::class],
                fn (string $class): object => $class === SurveyScenario::class ? new SurveyScenario($this->spy) : new $class(),
            ),
            $this->storage,
            $this->clock,
            listener: $listener,
        );
    }

    private function start(object $start): Outcome
    {
        return $this->engine()->start($this->chat, $start, 'Ann');
    }

    private function say(string $text, string $person = 'Ann'): Outcome
    {
        return $this->engine()->receive($this->message($text, person: $person));
    }

    private function press(int $option, MessageRecord|null $question = null, string $person = 'Ann'): Outcome
    {
        $question ??= $this->last();

        return $this->engine()->receive($this->message(null, $question->id . ':' . $option, $person));
    }

    private function message(string|null $text, string|null $button = null, string $person = 'Ann'): Incoming
    {
        return new Incoming(
            $this->chat,
            'event ' . ++$this->events,
            $person,
            $this->clock->now(),
            $text === null ? [] : [new Text($text)],
            $button,
        );
    }

    private function last(): MessageRecord
    {
        return $this->storage->lastMessage($this->chat) ?? $this->fail('Nothing was said.');
    }
}
