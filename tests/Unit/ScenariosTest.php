<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;
use EugeneErg\Dialogs\Exceptions\InvalidScenariosException;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * What is wrong with a scenario is known when the application starts.
 *
 * @internal
 */
final class ScenariosTest extends TestCase
{
    /**
     * @param list<class-string> $scenarios
     */
    #[Test]
    #[DataProvider('provideAMistakeIsFoundAtOnceCases')]
    public function aMistakeIsFoundAtOnce(array $scenarios, string $problem): void
    {
        try {
            new Scenarios($scenarios);
        } catch (InvalidScenariosException $exception) {
            $this->assertStringContainsString($problem, implode("\n", array_map(
                static fn (string $text): string => str_replace(__NAMESPACE__ . '\\', '', $text),
                $exception->problems,
            )));

            return;
        }

        $this->fail('Nothing was found.');
    }

    /**
     * @return iterable<string, array{list<class-string>, string}>
     */
    public static function provideAMistakeIsFoundAtOnceCases(): iterable
    {
        yield 'no name' => [[NoNameScenario::class], 'NoNameScenario has no name'];

        yield 'no start' => [[NoStartScenario::class], 'NoStartScenario has no method that takes a start'];

        yield 'two starts' => [[TwoStartsScenario::class], 'the scenario already starts by one()'];

        yield 'one start for two scenarios' => [[FineScenario::class, SameStartScenario::class], 'starts both'];

        yield 'one name for two scenarios' => [[FineScenario::class, SameNameScenario::class], 'The scenario "fine" is both'];

        yield 'one name for two steps' => [[SameStepNameScenario::class], 'The step "fine.ask" is both'];

        yield 'one answer for two methods' => [[TwiceScenario::class], 'string at Ask is already taken by one()'];

        yield 'a step without a method' => [[StuckScenario::class], 'there is no way out of Ask'];

        yield 'a step that only repeats itself' => [[RoundScenario::class], 'there is no way out of Ask'];

        yield 'a forgotten result' => [[OuterScenario::class, FineScenario::class], 'PickFine may end with Done, and there is no method for it'];

        yield 'an answer that never comes' => [[OuterScenario::class, FineScenario::class], 'PickFine never gives string'];

        yield 'an inner scenario nobody has given' => [[OuterScenario::class], 'starts no scenario'];

        yield 'an unknown way' => [[LostScenario::class], 'stdClass is no step, no result and starts no scenario'];

        yield 'an interface as a way' => [[VagueScenario::class], 'one cannot tell what comes next'];

        yield 'no way at all' => [[VoidScenario::class], 'start() must take a start or a step'];

        yield 'an enum without values' => [[PlainEnumScenario::class], 'an answer cannot be'];

        yield 'silence that never comes' => [[SilentScenario::class], 'has a method for Silence, but no RemindAfter'];

        yield 'silence nobody hears' => [[DeafScenario::class], 'has RemindAfter, but there is no method for Silence'];

        yield 'reminders out of order' => [[DeafScenario::class], 'intervals that grow, "PT1H" does not'];

        yield 'reminders that are no intervals' => [[DeafScenario::class], '"soon" does not'];

        yield 'a repeat of nothing' => [[RepeatScenario::class], 'at the start there is nothing to repeat'];

        yield 'silence cannot be passed' => [[PassScenario::class], 'only a message of a person can be passed'];

        yield 'any text for a consent' => [[ExactScenario::class], 'wants an exact answer, and the scenario takes any text'];

        yield 'a secret a result cannot do without' => [[SecretScenario::class], 'SecretDone::$card is Sensitive: give it a default'];

        yield 'a secret nobody would find' => [[SecretScenario::class], 'SecretDone::$box: say Sensitive here, not inside'];

        yield 'data that cannot be stored' => [[ServiceScenario::class], 'AskService::$scenarios'];
    }

    #[Test]
    public function allMistakesComeTogether(): void
    {
        try {
            new Scenarios([NoNameScenario::class, NoStartScenario::class]);
            $this->fail('Nothing was found.');
        } catch (InvalidScenariosException $exception) {
            $this->assertCount(2, $exception->problems);
            $this->assertStringContainsString("\n- ", $exception->getMessage());
        }
    }

    #[Test]
    public function scenariosAreCreatedOnlyWhenTheyAreNeeded(): void
    {
        $scenarios = new Scenarios([PizzaScenario::class], function (): never {
            $this->fail('No dialog has come to it yet.');
        });

        $this->assertSame(PizzaStart::class, $scenarios->map(PizzaScenario::class)->start);
    }

    #[Test]
    public function anUnknownScenarioHasNoMap(): void
    {
        $this->expectException(UnknownNameException::class);
        (new Scenarios([FineScenario::class]))->map(PizzaScenario::class);
    }
}

final readonly class Go
{
}

final readonly class GoOuter
{
}

#[Step('fine.ask')]
final readonly class Ask implements StepInterface
{
    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('fine.ask')]
final readonly class AskAgain implements StepInterface
{
    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('deaf')]
#[RemindAfter('P1D', 'PT1H', 'soon')]
final readonly class AskDeaf implements StepInterface
{
    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('service')]
final readonly class AskService implements StepInterface
{
    public function __construct(public Scenarios|string $scenarios)
    {
    }

    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Step('fine.pick')]
final readonly class PickFine implements SubdialogInterface
{
    public function start(): Go
    {
        return new Go();
    }
}

#[Result('fine.done')]
final readonly class Done implements ResultInterface
{
    public function message(): Message|null
    {
        return null;
    }
}

#[Scenario('fine')]
final readonly class FineScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function answer(Ask $step, string $text): Done
    {
        return new Done();
    }
}

final readonly class NoNameScenario
{
    public function start(Go $start): Done
    {
        return new Done();
    }
}

#[Scenario('no-start')]
final readonly class NoStartScenario
{
    public function answer(Ask $step, string $text): Done
    {
        return new Done();
    }
}

#[Scenario('two-starts')]
final readonly class TwoStartsScenario
{
    public function one(Go $start): Done
    {
        return new Done();
    }

    public function two(GoOuter $start): Done
    {
        return new Done();
    }
}

#[Scenario('same-start')]
final readonly class SameStartScenario
{
    public function start(Go $start): Done
    {
        return new Done();
    }
}

#[Scenario('fine')]
final readonly class SameNameScenario
{
    public function start(GoOuter $start): Done
    {
        return new Done();
    }
}

#[Scenario('same-step-name')]
final readonly class SameStepNameScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function answer(Ask|AskAgain $step, string $text): AskAgain|Done
    {
        return $step instanceof Ask ? new AskAgain() : new Done();
    }
}

final readonly class SecretBox
{
    public function __construct(#[Sensitive] public string|null $card)
    {
    }
}

#[Result('secret.done')]
final readonly class SecretDone implements ResultInterface
{
    public function __construct(#[Sensitive] public string $card, public SecretBox $box)
    {
    }

    public function message(): Message|null
    {
        return null;
    }
}

#[Scenario('secret')]
final readonly class SecretScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function one(Ask $step, string $text): SecretDone
    {
        return new SecretDone($text, new SecretBox($text));
    }
}

#[Scenario('twice')]
final readonly class TwiceScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function one(Ask $step, string $text): Done
    {
        return new Done();
    }

    public function two(Ask $step, int|string $text): Done
    {
        return new Done();
    }
}

#[Scenario('stuck')]
final readonly class StuckScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }
}

#[Scenario('round')]
final readonly class RoundScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function answer(Ask $step, string $text): Ask|Repeat
    {
        return $text === '' ? $step : new Repeat();
    }
}

#[Scenario('outer')]
final readonly class OuterScenario
{
    public function start(GoOuter $start): PickFine
    {
        return new PickFine();
    }

    public function answer(PickFine $step, string $text): Done
    {
        return new Done();
    }
}

#[Scenario('lost')]
final readonly class LostScenario
{
    public function start(Go $start): stdClass
    {
        return new stdClass();
    }
}

#[Scenario('vague')]
final readonly class VagueScenario
{
    public function start(Go $start): StepInterface
    {
        return new Ask();
    }
}

#[Scenario('void')]
final readonly class VoidScenario
{
    /**
     * @return Done
     */
    public function start(Go $start)
    {
        return new Done();
    }
}

enum Plain
{
    case One;
}

#[Scenario('plain-enum')]
final readonly class PlainEnumScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function answer(Ask $step, Plain $answer): Done
    {
        return new Done();
    }
}

#[Scenario('silent')]
final readonly class SilentScenario
{
    public function start(Go $start): Ask
    {
        return new Ask();
    }

    public function answer(Ask $step, Silence $silence): Done
    {
        return new Done();
    }
}

#[Scenario('deaf')]
final readonly class DeafScenario
{
    public function start(Go $start): AskDeaf
    {
        return new AskDeaf();
    }

    public function answer(AskDeaf $step, string $text): Done
    {
        return new Done();
    }
}

#[Scenario('repeat')]
final readonly class RepeatScenario
{
    public function start(Go $start): Repeat
    {
        return new Repeat();
    }
}

#[Scenario('service')]
final readonly class ServiceScenario
{
    public function start(Go $start): AskService
    {
        return new AskService('');
    }

    public function answer(AskService $step, string $text): Done
    {
        return new Done();
    }
}

#[Scenario('pass')]
final readonly class PassScenario
{
    public function start(Go $start): AskDeaf
    {
        return new AskDeaf();
    }

    public function silence(AskDeaf $step, Silence $silence): Done|Pass
    {
        return $silence->number === 1 ? new Pass() : new Done();
    }
}

#[Step('exact')]
#[ExactAnswer]
final readonly class AskExactly implements StepInterface
{
    public function message(): Message
    {
        return Message::text('?');
    }
}

#[Scenario('exact')]
final readonly class ExactScenario
{
    public function start(Go $start): AskExactly
    {
        return new AskExactly();
    }

    public function answer(AskExactly $step, string $text): Done
    {
        return new Done();
    }
}
