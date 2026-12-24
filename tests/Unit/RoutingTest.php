<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Closed;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Contracts\UsersInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Routing\Mode;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Tests\Support\Shop\AskMore;
use EugeneErg\Dialogs\Tests\Support\Shop\AskSizes;
use EugeneErg\Dialogs\Tests\Support\Shop\Bought;
use EugeneErg\Dialogs\Tests\Support\Shop\Helped;
use EugeneErg\Dialogs\Tests\Support\Shop\HelpScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\HelpStart;
use EugeneErg\Dialogs\Tests\Support\Shop\ShopScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\ShopStart;
use EugeneErg\Dialogs\Tests\Support\Shop\SupportScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\SupportStart;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;

/**
 * Where a message goes.
 *
 * @internal
 */
final class RoutingTest extends TestCase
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
     * @var array<string, string> users by persons
     */
    private array $users = [];

    private Open|null $other = null;

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->channel = new FakeChannel();
        $this->engine = new Engine(
            new Scenarios([HelpScenario::class, PizzaScenario::class, ShopScenario::class, SupportScenario::class]),
            $this->storage,
            $this->clock,
            $this->router(),
            $this->users(),
            $this->listener(),
        );
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function aCommandBeginsADialog(): void
    {
        $this->assertSame(OutcomeStatus::Ignored, $this->say('hello')->status);
        $this->assertEquals(new AskSizes(), $this->say('/order')->step);
        $this->assertEquals(new Bought(5, Size::Big), $this->say('40 cm')->result);
    }

    #[Test]
    public function aCommandReplacesWhatGoesOn(): void
    {
        $this->say('/order');
        $this->say('/order');

        $this->assertSame([CloseReason::Replaced], $this->reasons());
        $this->assertCount(1, $this->storage->findActive($this->chat()));
        $this->assertSame(['out-1'], array_column($this->channel->edited, 0), 'the buttons of the first are gone');
        $this->say('40 cm');
        $this->assertSame([CloseReason::Replaced, CloseReason::Finished], $this->reasons());
        $this->assertSame(OutcomeStatus::Ignored, $this->say('40 cm')->status);
    }

    /**
     * And nothing comes back when the new one is over.
     */
    #[Test]
    public function aReplacedDialogTakesThoseThatWaitForIt(): void
    {
        $this->say('/order');
        $this->say('/support');
        $this->say('/order');

        $this->assertSame([CloseReason::Replaced, CloseReason::Replaced], $this->reasons());
        $sent = count($this->channel->sent);
        $this->say('40 cm');
        $this->assertCount($sent + 1, $this->channel->sent);
    }

    #[Test]
    public function afterHelpTheQuestionIsAskedAgain(): void
    {
        $this->say('/order');
        $this->assertEquals(new Helped('We cook pizza'), $this->say('/help')->result);

        $this->assertSame(['What size?', 'We cook pizza', 'What size?'], $this->channel->texts());
        $this->assertEquals(new Bought(5, Size::Big), $this->press(1)->result);
    }

    #[Test]
    public function helpWithoutADialogIsJustHelp(): void
    {
        $this->say('/help');

        $this->assertSame(['We cook pizza'], $this->channel->texts());
    }

    #[Test]
    public function aForgottenQuestionDoesNotComeBack(): void
    {
        $this->say('/order');
        $this->clock->move('+2 days');
        $this->say('/help');

        $this->assertSame('We cook pizza', $this->last()->plain());
    }

    #[Test]
    public function interruptedDialogsComeBackOneByOne(): void
    {
        $this->say('/order');
        $this->say('/support');
        $this->say('/help');
        $this->assertSame('You ask: /support. Anything else?', $this->last()->plain());
        $this->say('no');

        $this->assertSame('What size?', $this->last()->plain());
        $this->assertSame([CloseReason::Finished, CloseReason::Finished], $this->reasons());
    }

    /**
     * The person has answered the order by its button while they talked to the support.
     */
    #[Test]
    public function aDialogThatHasGoneOnIsNotAskedAgain(): void
    {
        $this->say('/order');
        $order = $this->last();
        $this->clock->move('+1 minute');
        $this->say('/support');
        $this->clock->move('+1 minute');
        $this->press(1, $order);
        $this->say('no');

        $this->assertStringStartsWith('Glad to help', $this->last()->plain());
    }

    #[Test]
    public function aQuestionAskedMeanwhileIsNotRepeated(): void
    {
        $this->say('/pizza');
        $size = $this->last();
        $this->clock->move('+1 minute');
        $this->say('/support');
        $this->clock->move('+1 minute');
        $this->press(1, $size);
        $this->assertSame('A pizza of 40 cm. Where to?', $this->last()->plain());
        $this->press(1, $size);
        $this->say('no', replyTo: 'out-2');

        $this->assertStringStartsWith('Glad to help', $this->last()->plain());
    }

    #[Test]
    public function anInterruptedDialogDoesNotRemindWhileThePersonTalks(): void
    {
        $this->say('/order');
        $this->clock->move('+50 minutes');
        $this->say('/support');
        $this->clock->move('+50 minutes');
        $this->assertSame([], $this->engine->tick()->outcomes);
        $this->say('where is my order');
        $this->clock->move('+59 minutes');
        $this->assertSame([], $this->engine->tick()->outcomes);

        // the talk has been left
        $this->clock->move('+1 minute');
        $this->assertEquals(new AskSizes(), ($this->engine->tick()->outcomes[0] ?? null)?->step);
    }

    #[Test]
    public function dialogsMayGoSideBySide(): void
    {
        $this->say('/order');
        $order = $this->last();
        $this->say('/beside');
        $this->say('no');

        $this->assertStringStartsWith('Glad to help', $this->last()->plain(), 'nothing is asked again');
        $this->assertEquals(new Bought(5, Size::Big), $this->press(1, $order)->result);
    }

    #[Test]
    public function whatAScenarioPassesGoesToAnother(): void
    {
        $this->other = new Open(new SupportStart());
        $this->say('/order');
        $outcome = $this->say('where is my last order?');

        $this->assertEquals(new AskMore('where is my last order?', null, ['-']), $outcome->step, 'nothing is asked twice');
        $this->assertSame([], $this->closed, 'the order waits, though the router would replace it');
        $this->say('no');
        $this->assertSame('What size?', $this->last()->plain());
        $this->assertEquals(new Bought(5, Size::Big), $this->say('2')->result);
    }

    #[Test]
    public function whatNobodyTakesRepeatsTheQuestion(): void
    {
        $this->say('/order');

        $this->assertEquals(new AskSizes(), $this->say('where is my last order?')->step);
        $this->assertSame(['What size?', 'What size?'], $this->channel->texts());
    }

    #[Test]
    public function aReplyToAFinishedDialogKnowsItsResult(): void
    {
        $this->say('/order');
        $this->say('40 cm');
        $sent = 'out-' . count($this->channel->sent);
        $this->clock->move('+1 month');
        $this->say('/order');

        $outcome = $this->say('cancel it', replyTo: $sent);

        $this->assertEquals(new AskMore('cancel it', 5, ['-']), $outcome->step);
    }

    /**
     * It is not an answer to the question that waits now.
     */
    #[Test]
    public function aReplyToAFinishedDialogIsNotAnAnswer(): void
    {
        $this->say('/help');
        $this->say('/order');

        $this->assertSame(OutcomeStatus::Ignored, $this->say('40 cm', replyTo: 'out-1')->status);
        $this->assertSame(OutcomeStatus::Finished, $this->say('40 cm')->status);
    }

    #[Test]
    public function aReplyToAReplacedDialogIsAnOrdinaryMessage(): void
    {
        $this->say('/order');
        $this->say('/order');

        $this->assertSame(OutcomeStatus::Finished, $this->say('40 cm', replyTo: 'out-1')->status);
    }

    #[Test]
    public function inAGroupEveryoneHasTheirOwn(): void
    {
        $this->say('/order', person: 'Ann');
        $ann = $this->last();
        $this->say('/order', person: 'Bob');
        $this->assertSame([], $this->closed, 'Bob does not close the order of Ann');
        $this->assertSame(OutcomeStatus::Ignored, $this->press(0, $ann, 'Bob')->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('30 cm', person: 'Bob', replyTo: 'out-1')->status);

        $this->assertEquals(new Bought(5, Size::Small), $this->say('30 cm', person: 'Ann')->result);
        $this->assertEquals(new Bought(5, Size::Big), $this->say('40 cm', person: 'Bob')->result);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('cancel it', person: 'Bob', replyTo: 'out-3')->status, 'the order of Ann');
        $this->assertEquals(new AskMore('cancel it', 5, ['-']), $this->say('cancel it', person: 'Ann', replyTo: 'out-3')->step);
    }

    #[Test]
    public function thePersonMaySignInInTheMiddle(): void
    {
        $this->say('/support');
        $this->users = ['Ann' => '5'];
        $this->say('one');
        // asked once: the answer is kept
        $this->users = [];
        $this->say('no');

        $this->assertSame('Glad to help -, 5, 5', $this->last()->plain());
        $this->assertSame('5', $this->closed[0]->user);
    }

    #[Test]
    public function theApplicationKnowsWhomItWritesTo(): void
    {
        $this->engine->start($this->chat(), new SupportStart(), user: '5');
        $this->users = ['Bob' => '6'];
        $this->say('one', person: 'Bob');
        $this->say('no', person: 'Ann');

        $this->assertSame('Glad to help 5, 6, -', $this->last()->plain(), 'in a dialog of a chat the user is the one who writes');
        $this->assertSame('5', $this->closed[0]->user);
    }

    #[Test]
    public function theApplicationCancelsADialog(): void
    {
        $this->say('/order');
        $support = $this->say('/support')->dialogId ?? '';

        $this->assertSame(OutcomeStatus::Closed, $this->engine->cancel($support)->status);
        $this->outbox()->deliver();
        $this->assertSame([CloseReason::Cancelled], $this->reasons());
        $this->assertSame('What size?', $this->last()->plain(), 'the one that has waited goes on');
        $this->assertSame(OutcomeStatus::Ignored, $this->engine->cancel($support)->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->engine->cancel('unknown')->status);
    }

    #[Test]
    public function aTalkSeesWhatIsPassed(): void
    {
        $talk = Talk::with(new ShopScenario())->start(new ShopStart())->say('where is my order?')->assertPassed();

        $talk->assertAsked(new AskSizes())->press(Size::Big)->assertResult(new Bought(5, Size::Big));
        $this->assertCount(2, $talk->messages());
    }

    private function router(): RouterInterface
    {
        return new class(fn (): Open|null => $this->other) implements RouterInterface {
            /**
             * @param Closure(): (Open|null) $other
             */
            public function __construct(private readonly Closure $other)
            {
            }

            public function command(Incoming $message): Open|null
            {
                return match ($message->text()) {
                    '/order' => new Open(new ShopStart()),
                    '/pizza' => new Open(new PizzaStart(7)),
                    '/help' => new Open(new HelpStart(), Mode::Interrupt),
                    '/support' => new Open(new SupportStart(), Mode::Interrupt),
                    '/beside' => new Open(new SupportStart(), Mode::Beside),
                    default => null,
                };
            }

            public function reply(ResultInterface $about, Incoming $message): Open|null
            {
                return $about instanceof Bought ? new Open(new SupportStart($about->order)) : null;
            }

            public function other(Incoming $message): Open|null
            {
                return ($this->other)();
            }
        };
    }

    private function users(): UsersInterface
    {
        return new class(fn (string $person): string|null => $this->users[$person] ?? null) implements UsersInterface {
            /**
             * @param Closure(string): (string|null) $find
             */
            public function __construct(private readonly Closure $find)
            {
            }

            public function userOf(Chat $chat, string $person): string|null
            {
                return ($this->find)($person);
            }
        };
    }

    private function listener(): ListenerInterface
    {
        return new class(function (Closed $dialog): void {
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
    }

    /**
     * @return list<CloseReason>
     */
    private function reasons(): array
    {
        return array_map(static fn (Closed $dialog): CloseReason => $dialog->reason, $this->closed);
    }

    private function say(string $text, string $person = 'Ann', string|null $replyTo = null): Outcome
    {
        return $this->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            $person,
            $this->clock->now(),
            [new Text($text)],
            replyTo: $replyTo,
        ));
    }

    private function press(int $button, Outgoing|null $question = null, string $person = 'Ann'): Outcome
    {
        return $this->receive(new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            $person,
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
