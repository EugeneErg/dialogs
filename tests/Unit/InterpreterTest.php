<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use Closure;
use DateTimeImmutable;
use DomainException;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Internal\Messages;
use EugeneErg\Dialogs\Internal\Schemas;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Question;
use EugeneErg\Dialogs\Routing\Mode;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\Email;
use EugeneErg\Dialogs\Tests\Support\FakeInterpreter;
use EugeneErg\Dialogs\Tests\Support\Menu\MenuScenario;
use EugeneErg\Dialogs\Tests\Support\Menu\MenuStart;
use EugeneErg\Dialogs\Tests\Support\MovingClock;
use EugeneErg\Dialogs\Tests\Support\Pay\AskAmount;
use EugeneErg\Dialogs\Tests\Support\Pay\AskConsent;
use EugeneErg\Dialogs\Tests\Support\Pay\Consent;
use EugeneErg\Dialogs\Tests\Support\Pay\Paid;
use EugeneErg\Dialogs\Tests\Support\Pay\PayScenario;
use EugeneErg\Dialogs\Tests\Support\Pay\PayStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Tests\Support\Shop\AskMore;
use EugeneErg\Dialogs\Tests\Support\Shop\Bought;
use EugeneErg\Dialogs\Tests\Support\Shop\HelpScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\HelpStart;
use EugeneErg\Dialogs\Tests\Support\Shop\ShopScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\ShopStart;
use EugeneErg\Dialogs\Tests\Support\Shop\SupportScenario;
use EugeneErg\Dialogs\Tests\Support\Shop\SupportStart;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The interpreter writes, the scenario decides.
 *
 * @internal
 */
final class InterpreterTest extends TestCase
{
    private string $file;

    private TestStorageInterface $storage;

    private MovingClock $clock;

    private FakeInterpreter $interpreter;

    private int $events = 0;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
        $this->clock = new MovingClock();
        $this->understands(static fn (string $text): string|null => match ($text) {
            'the bigger one' => '40 cm',
            'five hundred' => '500',
            'well, maybe' => 'Pay',
            'invent something' => '50 cm',
            default => null,
        });
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[Test]
    public function aFreeSpeechBecomesAnAnswer(): void
    {
        $this->engine()->start($this->chat(), new ShopStart(), 'Ann');

        $this->assertEquals(new Bought(5, Size::Big), $this->say('the bigger one')->result);
        $this->assertEquals([[
            new Question('shop.size', 'What size?', ['30 cm', '40 cm'], ['type' => 'string', 'enum' => ['30 cm', '40 cm']]),
            'the bigger one',
        ]], $this->interpreter->asked);
    }

    #[Test]
    public function aScenarioKnowsThatItIsAGuess(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');

        $this->assertEquals(new AskConsent(500, '500'), $this->say('five hundred')->step);
    }

    #[Test]
    public function whatIsClearNeedsNoInterpreter(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');
        $this->say('/help');
        $this->say('500');
        $this->say('pay');
        $this->say('nobody waits for it');

        $this->assertSame([], $this->interpreter->asked);
    }

    #[Test]
    public function aConsentIsNeverGuessed(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');
        $this->say('500');

        $this->assertEquals(new AskConsent(500), $this->say('well, maybe')->step);
        $this->assertSame([], $this->interpreter->asked);
        $this->assertEquals(new Paid(500), $this->say('Pay')->result);
    }

    /**
     * A model invents, or the person has talked it into something.
     */
    #[Test]
    public function whatIsNotAnAnswerIsNotTaken(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');

        $this->assertEquals(new AskAmount(), $this->say('invent something')->step);
        $this->assertCount(1, $this->interpreter->asked);
        $this->assertStringContainsString(
            'It is not a sum: invent something',
            Messages::make($this->storage->lastMessage($this->chat())->content ?? '')->plain(),
            'the scenario gets the words of the person',
        );
    }

    #[Test]
    public function whatIsNotUnderstoodGoesItsWay(): void
    {
        $this->engine()->start($this->chat(), new ShopStart(), 'Ann');

        $this->assertEquals(new AskMore('where is my last order?', null, ['-']), $this->say('where is my last order?')->step);
    }

    /**
     * It also shows that the chat is free while the interpreter thinks: otherwise the second message would not go.
     */
    #[Test]
    public function aGuessForAPassedQuestionIsDropped(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');
        $this->understands(function (string $text): string|null {
            if ($text === 'slowly') {
                $this->say('700');
                $this->say('Cancel');

                return '500';
            }

            return null;
        });

        $this->assertEquals(new AskAmount(), $this->say('slowly')->step, 'the same question, but asked anew');
    }

    #[Test]
    public function anInterpreterThatIsDownDoesNotStopTheBot(): void
    {
        $this->engine()->start($this->chat(), new PayStart(), 'Ann');
        $this->understands(static fn (): never => throw new DomainException('no money for the model'));
        $message = $this->message('five hundred');
        $outcome = $this->engine()->receive($message);

        $this->assertSame(OutcomeStatus::Asked, $outcome->status);
        $this->assertSame('no money for the model', $outcome->exception?->getMessage());
        $this->assertSame(OutcomeStatus::Duplicate, $this->engine()->receive($message)->status);
        $this->assertCount(1, $this->interpreter->asked);
    }

    /**
     * The person sees what they have been understood as, in place of the buttons.
     */
    #[Test]
    public function aGuessIsShownAsTheAnswer(): void
    {
        $this->understands(static fn (): string => 'Salad');
        $this->engine()->start($this->chat(), new MenuStart(), 'Ann');
        $question = $this->storage->lastMessage($this->chat())->id ?? '';
        $this->say('something green');
        $this->storage->finish($question, null, $this->clock->now());

        $this->assertSame('Salad', $this->storage->leaseEdit($this->clock->now(), $this->clock->now(), null)?->chosen);
    }

    #[Test]
    public function aTalkUnderstandsToo(): void
    {
        Talk::with(new PayScenario())->interpreter($this->interpreter)->start(new PayStart())
            ->say('five hundred')->assertAsked(new AskConsent(500, '500'))
            ->say('well, maybe')->assertAsked(new AskConsent(500, '500'))
            ->press(Consent::Cancel)->say('invent something')->assertAsked(new AskAmount())
            ->assertSaid('It is not a sum: invent something');
    }

    /**
     * @param list<string> $inputs
     * @param list<Option> $options
     * @param array<string, mixed>|null $schema
     */
    #[Test]
    #[DataProvider('provideASchemaTellsWhatAnAnswerIsCases')]
    public function aSchemaTellsWhatAnAnswerIs(array $inputs, array $options, array|null $schema): void
    {
        $this->assertSame($schema, Schemas::of($inputs, $options));
    }

    /**
     * @return iterable<string, array{list<string>, list<Option>, array<string, mixed>|null}>
     */
    public static function provideASchemaTellsWhatAnAnswerIsCases(): iterable
    {
        $yes = new Option('1', 'Yes');

        yield 'options of two kinds' => [[Choice::class, Size::class], [$yes], ['type' => 'string', 'enum' => ['Yes']]];

        yield 'several' => [['int', Choice::class], [$yes], ['anyOf' => [['type' => 'integer'], ['type' => 'string', 'enum' => ['Yes']]]]];

        yield 'a type of the application' => [[Email::class], [], ['type' => 'string', 'description' => 'Email']];

        yield 'files only' => [[Files::class], [], null];

        yield 'no buttons' => [[Choice::class], [], null];

        yield 'a number' => [['float'], [], ['type' => 'number']];

        yield 'a date' => [[DateTimeImmutable::class], [], [
            'type' => 'string',
            'pattern' => '^\\d{4}-\\d{2}-\\d{2}( \\d{2}:\\d{2})?$',
            'description' => 'A date, with a time if it is asked for: 2026-12-31 or 2026-12-31 18:30',
        ]];
    }

    /**
     * @param Closure(string): (string|null) $understand
     */
    private function understands(Closure $understand): void
    {
        $this->interpreter = new FakeInterpreter($understand);
    }

    private function engine(): Engine
    {
        $router = new class() implements RouterInterface {
            public function command(Incoming $message): Open|null
            {
                return $message->text() === '/help' ? new Open(new HelpStart(), Mode::Interrupt) : null;
            }

            public function reply(ResultInterface $about, Incoming $message): Open|null
            {
                return null;
            }

            public function other(Incoming $message): Open|null
            {
                return str_starts_with($message->text() ?? '', 'where') ? new Open(new SupportStart()) : null;
            }
        };

        return new Engine(
            new Scenarios([HelpScenario::class, MenuScenario::class, PayScenario::class, ShopScenario::class, SupportScenario::class]),
            $this->storage,
            $this->clock,
            $router,
            interpreter: $this->interpreter,
        );
    }

    private function say(string $text): Outcome
    {
        return $this->engine()->receive($this->message($text));
    }

    private function message(string $text): Incoming
    {
        return new Incoming($this->chat(), 'event ' . ++$this->events, 'Ann', $this->clock->now(), [new Text($text)]);
    }

    private function chat(): Chat
    {
        return new Chat('fake', '7');
    }
}
