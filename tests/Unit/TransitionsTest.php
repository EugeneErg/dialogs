<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\ParsedInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;
use EugeneErg\Dialogs\Exceptions\DeadOptionException;
use EugeneErg\Dialogs\Exceptions\TooManyScenariosException;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Internal\Frame;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\Cancel\Cancelled;
use EugeneErg\Dialogs\Tests\Support\Cancel\CancelScenario;
use EugeneErg\Dialogs\Tests\Support\Cancel\CancelStart;
use EugeneErg\Dialogs\Transition\Back;
use EugeneErg\Dialogs\Transition\Repeat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const FILTER_VALIDATE_EMAIL;

/**
 * A profile asks a name, an address by a scenario of its own, and an age. "back" and "support" work at any question.
 *
 * @internal
 */
final class TransitionsTest extends TestCase
{
    #[Test]
    public function anotherScenarioAnswersAStep(): void
    {
        $talk = $this->talk()->say('Ann')->assertAsked(new AskCity());
        $talk->say('Paris')->assertAsked(new AskStreet('Paris'))->say('Rivoli')->assertAsked(new AskAge('Ann', 'Paris, Rivoli'));

        $this->assertCount(4, $talk->messages(), 'the last words of the inner scenario are not said');
        $talk->say('33')->assertResult(new Profile('Ann', 'Paris, Rivoli', 33));
    }

    #[Test]
    public function anyResultOfTheInnerScenarioComes(): void
    {
        $this->talk()->say('Ann')->say('nowhere')->assertAsked(new AskAge('Ann', null));
    }

    #[Test]
    public function backGoesToTheQuestionBefore(): void
    {
        $this->talk()->say('Ann')->say('Paris')->say('back')->assertAsked(new AskCity())
            ->say('Rome')->assertAsked(new AskStreet('Rome'));
    }

    #[Test]
    public function backLeavesTheInnerScenarioAndComesIntoIt(): void
    {
        $talk = $this->talk()->say('Ann')->say('back')->assertAsked(new AskName());
        $talk->say('Bob')->say('Paris')->say('Rivoli')->assertAsked(new AskAge('Bob', 'Paris, Rivoli'));

        // before the age was the address, and it is asked from the beginning
        $talk->say('back')->assertAsked(new AskCity())->say('back')->assertAsked(new AskName());
    }

    #[Test]
    public function backAtTheFirstQuestionRepeatsIt(): void
    {
        $talk = $this->talk()->say('back')->assertAsked(new AskName());

        $this->assertCount(2, $talk->messages());
    }

    /**
     * Otherwise a menu that never ends would grow in the storage.
     */
    #[Test]
    public function theWayBackHasALimit(): void
    {
        $frame = new Frame(ProfileScenario::class, new AskStreet('0'));

        for ($number = 1; $number <= 60; ++$number) {
            $frame = $frame->to(new AskStreet((string) $number));
        }

        $this->assertCount(50, $frame->history);
        $this->assertEquals(new AskStreet('59'), $frame->back()?->step);
    }

    #[Test]
    public function aScenarioHandsOverToAnother(): void
    {
        $this->talk()->say('support')->assertAsked(new AskTopic())->press('pay')->assertResult(new Helped('pay'));
    }

    /**
     * The one that has called it gets the results of the new one.
     */
    #[Test]
    public function theInnerScenarioHandsOverToo(): void
    {
        $this->talk()->say('Ann')->say('support')->assertAsked(new AskTopic())->press('pay')
            ->assertAsked(new AskAge('Ann', 'asked support about pay'));
    }

    #[Test]
    public function aScenarioMayTakeWhatIsUnclear(): void
    {
        $this->talk()->say('Ann')->say('nowhere')->say('many')->assertAsked(new AskAge('Ann', null))
            ->assertSaid("Not a number: many\n\nHow old are you?");
    }

    #[Test]
    public function aScenarioMayAskNothing(): void
    {
        $talk = Talk::with(new CancelScenario())->start(new CancelStart())->assertResult(new Cancelled())->assertSaid('Cancelled');

        $this->assertCount(1, $talk->messages());
    }

    #[Test]
    public function scenariosDoNotGoRoundForever(): void
    {
        $this->expectException(TooManyScenariosException::class);
        Talk::with(new PingScenario(), new PongScenario())->start(new PingStart());
    }

    #[Test]
    public function aButtonNobodyTakesIsFoundWhenItIsShown(): void
    {
        $this->expectException(DeadOptionException::class);
        $this->expectExceptionMessage('AskTopic offers "Payment"');
        Talk::with(new ForgetfulScenario())->start(new ForgetfulStart());
    }

    /**
     * Nobody waits for an answer to the last words: such a button would do nothing.
     */
    #[Test]
    public function theLastWordsHaveNoAnswers(): void
    {
        $this->expectException(DeadOptionException::class);
        Talk::with(new FarewellScenario())->start(new FarewellStart());
    }

    #[Test]
    #[DataProvider('provideAnAnswerIsReadByItsTypeCases')]
    public function anAnswerIsReadByItsType(string $text, float|int|object|string $value): void
    {
        $scenario = new AnythingScenario();
        Talk::with($scenario)->start(new AnythingStart())->say($text);

        $this->assertEquals([$value], $scenario->answers);
    }

    /**
     * @return iterable<string, array{string, float|int|object|string}>
     */
    public static function provideAnAnswerIsReadByItsTypeCases(): iterable
    {
        yield 'an integer' => ['-5', -5];

        yield 'more than an integer holds' => ['99999999999999999999', 1e20];

        yield 'a decimal comma' => ['2,5', 2.5];

        yield 'a date' => ['31.12.2026', new DateTimeImmutable('2026-12-31')];

        yield 'a time' => ['2026-12-31 18:30', new DateTimeImmutable('2026-12-31 18:30')];

        yield 'a day there is not' => ['31.02.2026', '31.02.2026'];

        yield 'a type of the application' => ['ann@example.com', new Email('ann@example.com')];

        yield 'a text' => [' word ', 'word'];

        yield 'an exponent is a text' => ['1e5', '1e5'];
    }

    /**
     * An event may be waited for by its interface.
     */
    #[Test]
    public function anEventComesByItsParent(): void
    {
        $scenario = new AnythingScenario();
        $event = new Paid(5);
        Talk::with($scenario)->start(new AnythingStart())->signal($event);

        $this->assertSame([$event], $scenario->answers);
    }

    private function talk(): Talk
    {
        return Talk::with(new ProfileScenario(), new AddressScenario(), new SupportScenario())->start(new ProfileStart());
    }
}

final readonly class ProfileStart
{
}

final readonly class AddressStart
{
}

final readonly class SupportStart
{
}

final readonly class PingStart
{
}

final readonly class PongStart
{
}

final readonly class ForgetfulStart
{
}

final readonly class AnythingStart
{
}

#[Step('name')]
final readonly class AskName implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What is your name?');
    }
}

#[Step('address')]
final readonly class PickAddress implements SubdialogInterface
{
    public function __construct(public string $name)
    {
    }

    public function start(): AddressStart
    {
        return new AddressStart();
    }
}

#[Step('age')]
final readonly class AskAge implements StepInterface
{
    public function __construct(public string $name, public string|null $address)
    {
    }

    public function message(): Message
    {
        return Message::text('How old are you?');
    }
}

#[Step('city')]
final readonly class AskCity implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What city?');
    }
}

#[Step('street')]
final readonly class AskStreet implements StepInterface
{
    public function __construct(public string $city)
    {
    }

    public function message(): Message
    {
        return Message::text('What street?');
    }
}

#[Step('topic')]
final readonly class AskTopic implements StepInterface
{
    public function message(): Message
    {
        return Message::text('What about?')->choices(new Option('pay', 'Payment'), new Option('other', 'Something else'));
    }
}

#[Step('anything')]
final readonly class AskAnything implements StepInterface
{
    public function message(): Message
    {
        return Message::text('Say anything');
    }
}

#[Result('profile')]
final readonly class Profile implements ResultInterface
{
    public function __construct(public string $name, public string|null $address, public int $age)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}

#[Result('address')]
final readonly class Address implements ResultInterface
{
    public function __construct(public string $text)
    {
    }

    public function message(): Message
    {
        return Message::text('The address is saved');
    }
}

#[Result('no-address')]
final readonly class NoAddress implements ResultInterface
{
    public function message(): Message|null
    {
        return null;
    }
}

#[Result('helped')]
final readonly class Helped implements ResultInterface
{
    public function __construct(public string $topic)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}

final readonly class Email implements ParsedInterface
{
    public function __construct(public string $value)
    {
    }

    public static function parse(string $text): static|null
    {
        return filter_var($text, FILTER_VALIDATE_EMAIL) === false ? null : new self($text);
    }
}

interface PaymentEvent
{
}

final readonly class Paid implements PaymentEvent
{
    public function __construct(public int $order)
    {
    }
}

#[Scenario('profile')]
final readonly class ProfileScenario
{
    public function start(ProfileStart $start): AskName
    {
        return new AskName();
    }

    public function name(AskName $step, string $name): Back|PickAddress|SupportStart
    {
        return match ($name) {
            'back' => new Back(),
            'support' => new SupportStart(),
            default => new PickAddress($name),
        };
    }

    public function address(PickAddress $step, Address|Helped|NoAddress $result): AskAge
    {
        return new AskAge($step->name, match (true) {
            $result instanceof Address => $result->text,
            $result instanceof Helped => 'asked support about ' . $result->topic,
            default => null,
        });
    }

    public function age(AskAge $step, int $age): Profile
    {
        return new Profile($step->name, $step->address, $age);
    }

    public function notAge(AskAge $step, Unclear $answer): Back|Repeat
    {
        return $answer->text === 'back' ? new Back() : new Repeat('Not a number: ' . $answer->text);
    }
}

#[Scenario('address')]
final readonly class AddressScenario
{
    public function start(AddressStart $start): AskCity
    {
        return new AskCity();
    }

    public function city(AskCity $step, string $city): AskStreet|Back|NoAddress|SupportStart
    {
        return match ($city) {
            'back' => new Back(),
            'nowhere' => new NoAddress(),
            'support' => new SupportStart(),
            default => new AskStreet($city),
        };
    }

    public function street(AskStreet $step, string $street): Address|Back
    {
        return $street === 'back' ? new Back() : new Address("{$step->city}, {$street}");
    }
}

#[Scenario('support')]
final readonly class SupportScenario
{
    public function start(SupportStart $start): AskTopic
    {
        return new AskTopic();
    }

    public function topic(AskTopic $step, Choice $topic): Helped
    {
        return new Helped($topic->value);
    }
}

#[Scenario('ping')]
final readonly class PingScenario
{
    public function start(PingStart $start): PongStart
    {
        return new PongStart();
    }
}

#[Scenario('pong')]
final readonly class PongScenario
{
    public function start(PongStart $start): PingStart
    {
        return new PingStart();
    }
}

#[Scenario('forgetful')]
final readonly class ForgetfulScenario
{
    public function start(ForgetfulStart $start): AskTopic
    {
        return new AskTopic();
    }

    public function topic(AskTopic $step, string $topic): Helped
    {
        return new Helped($topic);
    }
}

#[Scenario('anything')]
final class AnythingScenario
{
    /**
     * @var list<float|int|object|string>
     */
    public array $answers = [];

    public function start(AnythingStart $start): AskAnything
    {
        return new AskAnything();
    }

    public function answer(AskAnything $step, DateTimeImmutable|Email|float|int|PaymentEvent|string $answer): Cancelled
    {
        $this->answers = [...$this->answers, $answer];

        return new Cancelled();
    }
}

final readonly class FarewellStart
{
}

#[Result('farewell')]
final readonly class Farewell implements ResultInterface
{
    public function message(): Message
    {
        return Message::text('Bye')->choices(new Option('1', 'Wait'));
    }
}

#[Scenario('farewell')]
final readonly class FarewellScenario
{
    public function start(FarewellStart $start): Farewell
    {
        return new Farewell();
    }
}
