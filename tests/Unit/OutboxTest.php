<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use DateInterval;
use DomainException;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Delivery;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Exceptions\UnknownChannelException;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\File;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\Menu\AskPhoto;
use EugeneErg\Dialogs\Tests\Support\Menu\Dish;
use EugeneErg\Dialogs\Tests\Support\Menu\MenuScenario;
use EugeneErg\Dialogs\Tests\Support\Menu\MenuStart;
use EugeneErg\Dialogs\Tests\Support\Menu\Served;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\Survey\AskWord;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyScenario;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyStart;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

use function count;

/**
 * The engine, the storage and a channel together.
 *
 * @internal
 */
final class OutboxTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private Engine $engine;

    private FakeChannel $channel;

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->engine = new Engine(
            new Scenarios([MenuScenario::class, PizzaScenario::class, SurveyScenario::class]),
            $this->storage,
            $this->clock,
        );
        $this->channel = new FakeChannel();
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    /**
     * The same scenario by a rich messenger and by SMS.
     */
    #[Test]
    #[DataProvider('provideOneScenarioGoesByAnyChannelCases')]
    public function oneScenarioGoesByAnyChannel(FakeChannel $channel): void
    {
        $this->channel = $channel;
        $this->start(new MenuStart());
        $last = $this->last();
        $answer = $last->buttons === [] ? $this->message([new Text('2')]) : $this->message(button: $last->buttons[1]->mark);
        $this->assertEquals(new AskPhoto(Dish::Salad), $this->receive($answer)->step);

        $photo = new Files([new File(AttachmentKind::Image, 'photo')], 'here');
        $this->assertEquals(new Served(Dish::Salad, 'photo', 'here'), $this->receive($this->message([$photo]))->result);
        $this->assertSame('Bon appetit!', $this->last()->plain());
    }

    /**
     * @return iterable<string, array{FakeChannel}>
     */
    public static function provideOneScenarioGoesByAnyChannelCases(): iterable
    {
        yield 'rich' => [new FakeChannel()];

        yield 'SMS' => [FakeChannel::poor()];

        yield 'one button' => [new FakeChannel(new Limits(buttons: 1))];
    }

    /**
     * The step takes a text and no files.
     */
    #[Test]
    public function whatIsWrittenUnderAFileIsAText(): void
    {
        $this->start(new SurveyStart());
        $photo = new Files([new File(AttachmentKind::Image, 'photo')], 'one');

        $this->assertEquals(new AskWord(['one']), $this->receive($this->message([$photo]))->step);
        $this->assertSame('one', $this->message([$photo])->text());
    }

    #[Test]
    public function aReplyToAnyPartIsAnAnswer(): void
    {
        $this->start(new MenuStart());
        $this->assertCount(3, $this->channel->sent, 'two pictures and a text');
        $this->start(new SurveyStart());

        // the last dialog would take the text, but the person replies to a picture of the other
        $outcome = $this->receive($this->message([new Text('Soup')], replyTo: 'out-2'));

        $this->assertEquals(new AskPhoto(Dish::Soup), $outcome->step);
    }

    #[Test]
    public function aReplyReachesAForgottenQuestion(): void
    {
        $this->start(new MenuStart());
        $this->clock->move('+1 month');

        $this->assertSame(OutcomeStatus::Ignored, $this->receive($this->message([new Text('Soup')]))->status);
        $this->assertSame(OutcomeStatus::Asked, $this->receive($this->message([new Text('Soup')], replyTo: 'out-3'))->status);
        $this->assertSame(OutcomeStatus::Stale, $this->receive($this->message([new Text('Soup')], replyTo: 'out-3'))->status);
    }

    #[Test]
    public function aReplyToNothingOfOursIsAnOrdinaryMessage(): void
    {
        $this->start(new MenuStart());

        $this->assertSame(OutcomeStatus::Asked, $this->receive($this->message([new Text('Soup')], replyTo: 'unknown'))->status);
    }

    #[Test]
    public function aMessageIsQuotedAndAPressIsNot(): void
    {
        $this->start(new MenuStart());
        $this->receive($this->message(button: $this->last()->buttons[0]->mark));
        $this->assertNull($this->last()->replyTo);

        $this->receive($this->message([new Files([new File(AttachmentKind::Image, 'photo')])], messageId: 'in-5'));
        $this->assertSame('in-5', $this->last()->replyTo);
    }

    #[Test]
    public function theButtonsGoWhenTheQuestionIsAnswered(): void
    {
        $this->start(new MenuStart());
        $this->receive($this->message([new Text('any')]));
        $this->assertSame([], $this->channel->edited, 'the question still waits');
        $this->receive($this->message(button: $this->last()->buttons[1]->mark));

        $this->assertSame(['out-3', 'out-6'], array_column($this->channel->edited, 0), 'both copies of the question');
        $this->assertSame("What will you have?\n\n✓ Salad", $this->channel->edited[0][1]->plain());
        $this->assertSame([], $this->channel->edited[0][1]->buttons);
    }

    #[Test]
    public function anAnswerInWordsIsShownToo(): void
    {
        $this->start(new MenuStart());
        $this->receive($this->message([new Text('soup')]));

        $this->assertSame("What will you have?\n\n✓ Soup", $this->channel->edited[0][1]->plain());
    }

    #[Test]
    public function nothingIsEditedWhereItCannotBe(): void
    {
        foreach ([new Limits(canEdit: false), new Limits(buttons: 0)] as $limits) {
            $this->channel = new FakeChannel($limits);
            $this->start(new MenuStart());
            $this->receive($this->message([new Text('Soup')]));
            $this->assertSame([], $this->channel->edited);
        }
    }

    #[Test]
    public function aFailureOfTheNetworkLosesNothing(): void
    {
        $this->channel->trouble = static fn (): never => throw new DomainException('no network');
        $delivery = $this->start(new SurveyStart());
        $this->assertCount(1, $delivery->exceptions);
        $this->receive($this->message([new Text('one')]));

        $this->channel->trouble = null;
        $this->assertEquals(new Delivery(0, [], []), $this->outbox()->deliver(), 'not at once: it may still be on its way');
        $this->clock->move('+1 minute');
        $this->assertSame(2, $this->outbox()->deliver()->sent);
        $this->assertSame(0, $this->outbox()->deliver()->sent);
    }

    /**
     * Three messages of the messenger are one of ours, and the network fails at the second.
     */
    #[Test]
    public function whatHasGoneIsNotSentAgain(): void
    {
        $this->channel->trouble = fn () => count($this->channel->sent) === 1 ? throw new DomainException('no network') : null;
        $this->start(new MenuStart());
        $this->assertCount(1, $this->channel->sent);

        $this->channel->trouble = null;
        $this->clock->move('+1 minute');
        $this->outbox()->deliver();

        $this->assertCount(3, $this->channel->sent);
        $this->assertSame('https://a.b/2.png', $this->channel->sent[1][1]->attachment?->source);
    }

    #[Test]
    public function aTroubleOfOneChatDoesNotHoldOthers(): void
    {
        $this->channel->trouble = static fn (Chat $chat) => $chat->address === '1' ? throw new DomainException('no network') : null;

        foreach (['1', '2', '3'] as $address) {
            $this->engine->start(new Chat('fake', $address), new SurveyStart());
        }

        $this->engine->start(new Chat('unknown', '4'), new SurveyStart());
        $this->engine->start(new Chat('fake', '5'), new SurveyStart());
        $delivery = $this->outbox()->deliver();

        $this->assertSame(3, $delivery->sent);
        $this->assertCount(2, $delivery->exceptions);
        // nobody promises an order between chats
        $unknown = array_filter(
            $delivery->exceptions,
            static fn (Throwable $exception): bool => $exception instanceof UnknownChannelException,
        );
        $this->assertCount(1, $unknown);
        $this->assertEqualsCanonicalizing(['2', '3', '5'], array_column($this->channel->sent, 0));
    }

    #[Test]
    public function theMessengerAsksToWait(): void
    {
        $until = $this->clock->now()->modify('+30 seconds');
        $this->channel->trouble = static fn (Chat $chat) => $chat->address === '1' ? new Later($until) : null;
        $this->engine->start(new Chat('fake', '1'), new SurveyStart());
        $this->engine->start(new Chat('fake', '2'), new SurveyStart());
        $this->assertEquals(new Delivery(1, [], []), $this->outbox()->deliver());

        $this->channel->trouble = null;
        $this->clock->move('+29 seconds');
        $this->assertSame(0, $this->outbox()->deliver()->sent);
        $this->clock->move('+1 second');
        $this->assertSame(1, $this->outbox()->deliver()->sent);
    }

    /**
     * Its clock is behind ours: without a check it would be asked again and again at once.
     */
    #[Test]
    public function aMomentInThePastIsNotAsked(): void
    {
        $asked = 0;
        $past = $this->clock->now()->modify('-1 hour');
        $this->channel->trouble = static function () use (&$asked, $past): Later {
            return ++$asked < 5 ? new Later($past) : throw new DomainException('asked in a circle');
        };
        $this->start(new SurveyStart());

        $this->assertSame(1, $asked);
    }

    #[Test]
    public function whatIsRejectedDoesNotHoldTheNext(): void
    {
        $rejected = new Rejected(Reason::Blocked, '403');
        $this->channel->trouble = static fn (Chat $chat, Outgoing $message) => $message->plain() === 'What size?' ? $rejected : null;
        $this->engine->start(new Chat('fake', '7'), new PizzaStart(7));
        $this->engine->start(new Chat('fake', '7'), new SurveyStart());
        $delivery = $this->outbox()->deliver();

        $this->assertSame(1, $delivery->sent);
        $this->assertSame($rejected, $delivery->rejected[0][1]);
        $this->assertSame('pizza.size', $delivery->rejected[0][0]->name);
    }

    #[Test]
    public function aMessageIsGivenUpInADay(): void
    {
        $this->channel->trouble = static fn (): never => throw new DomainException('no network');
        $this->start(new SurveyStart());
        $this->clock->move('+23 hours');
        $this->assertSame([], $this->outbox()->deliver()->rejected);
        $this->clock->move('+1 hour');

        $this->assertSame(Reason::Expired, $this->outbox()->deliver()->rejected[0][1]->reason);
        $this->clock->move('+1 hour');
        $this->assertEquals(new Delivery(0, [], []), $this->outbox()->deliver());
    }

    #[Test]
    public function aFailureOfAnEditHarmsNobody(): void
    {
        $this->start(new MenuStart());
        $mark = $this->last()->buttons[0]->mark;
        $this->channel->trouble = static fn (Chat $chat, Outgoing $message) => $message->plain() === 'Show us your table'
            ? null
            : throw new DomainException('no network');
        $message = $this->message(button: $mark);
        $this->engine->receive($message);

        $this->assertEquals(new Delivery(1, [], []), $this->outbox()->answer($message));
        $this->channel->trouble = null;
        $this->clock->move('+1 hour');
        $this->outbox()->deliver();
        $this->assertSame([], $this->channel->edited, 'it is not tried again');
    }

    #[Test]
    public function anEditWaitsWhenTheMessengerAsks(): void
    {
        $this->start(new MenuStart());
        $until = $this->clock->now()->modify('+30 seconds');
        $this->channel->trouble = static fn () => new Later($until);
        $this->receive($this->message([new Text('Soup')]));
        $this->channel->trouble = null;
        $this->clock->move('+30 seconds');
        $this->outbox()->deliver();

        $this->assertCount(1, $this->channel->edited);
    }

    #[Test]
    public function aPressIsAcknowledged(): void
    {
        $this->start(new MenuStart());
        $this->receive($this->message([new Text('any')]));
        $this->assertSame([], $this->channel->acknowledged);
        $this->receive($this->message(button: $this->last()->buttons[0]->mark));

        $this->assertSame(['event 2'], $this->channel->acknowledged);
    }

    #[Test]
    public function marksOfButtonsFitAnyMessenger(): void
    {
        $this->start(new MenuStart());

        foreach ($this->last()->buttons as $button) {
            $this->assertMatchesRegularExpression('~^[0-9a-f:]{1,29}$~D', $button->mark ?? '');
        }
    }

    private function start(object $start): Delivery
    {
        $this->engine->start($this->chat(), $start, 'Ann');

        return $this->outbox()->deliver($this->chat());
    }

    private function receive(Incoming $message): Outcome
    {
        $outcome = $this->engine->receive($message);
        $this->outbox()->answer($message);

        return $outcome;
    }

    /**
     * @param list<object> $parts
     */
    private function message(
        array $parts = [],
        string|null $button = null,
        string|null $messageId = null,
        string|null $replyTo = null,
    ): Incoming {
        return new Incoming(
            $this->chat(),
            'event ' . ++$this->events,
            'Ann',
            $this->clock->now(),
            $parts,
            $button,
            $messageId,
            $replyTo,
        );
    }

    private function outbox(): Outbox
    {
        return new Outbox($this->engine, $this->storage, ['fake' => $this->channel], $this->clock, new DateInterval('PT1M'));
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
