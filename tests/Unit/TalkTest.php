<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Map\Way;
use EugeneErg\Dialogs\Testing\Talk;
use EugeneErg\Dialogs\Tests\Support\Pizza\Abandoned;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;
use EugeneErg\Dialogs\Tests\Support\Pizza\Ordered;
use EugeneErg\Dialogs\Tests\Support\Pizza\OrderPaid;
use EugeneErg\Dialogs\Tests\Support\Pizza\OutOfArea;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Tests\Support\Pizza\WaitPayment;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;

/**
 * An order from the first word to the last, as an application would test it.
 *
 * @internal
 */
final class TalkTest extends TestCase
{
    #[Test]
    public function anOrder(): void
    {
        $this->talk()
            ->assertAsked(new AskSize(7))
            ->press(Size::Big)
            ->assertAsked(new AskAddress(7, Size::Big))
            ->assertSaid('A pizza of 40 cm')
            ->say('Main street, 1')
            ->assertAsked(new WaitPayment(700))
            ->signal(new OrderPaid(700))
            ->assertResult(new Ordered(700))
            ->assertSaid('Paid');
    }

    #[Test]
    public function aScenarioMayEndInAnotherWay(): void
    {
        $this->talk()->press(Size::Small)->say('The Moon')->assertResult(new OutOfArea('The Moon'));
    }

    #[Test]
    #[DataProvider('provideAButtonMayBeWrittenCases')]
    public function aButtonMayBeWritten(string $text): void
    {
        $this->talk()->say($text)->assertAsked(new AskAddress(7, Size::Big));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAButtonMayBeWrittenCases(): iterable
    {
        yield 'its text' => ['40 cm'];

        yield 'in another case, with spaces' => [' 40 CM '];

        yield 'its number' => ['2'];
    }

    #[Test]
    #[DataProvider('provideAnythingElseRepeatsTheQuestionCases')]
    public function anythingElseRepeatsTheQuestion(string $text): void
    {
        $talk = $this->talk()->say($text)->assertAsked(new AskSize(7))->assertSaid('What size?');

        $this->assertCount(2, $talk->messages());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnythingElseRepeatsTheQuestionCases(): iterable
    {
        yield 'another text' => ['any'];

        yield 'nothing' => ['  '];

        yield 'a number there is not' => ['3'];

        yield 'zero' => ['0'];

        // the value is ours: the person has never seen it
        yield 'the value of a button' => ['40'];
    }

    #[Test]
    public function silenceComesInItsTime(): void
    {
        $talk = $this->talk()->wait('PT59M');
        $this->assertCount(1, $talk->messages());

        $talk->wait('PT1M')->assertAsked(new AskSize(7))->assertSaid("Are you here?\n\nWhat size?");
        $talk->wait('PT22H59M')->assertAsked(new AskSize(7));
        // a day from the question, not from the first reminder
        $talk->wait('PT1M')->assertResult(new Abandoned());
        $this->assertCount(2, $talk->messages(), 'it ends in silence');
    }

    #[Test]
    public function anAnswerCancelsTheReminders(): void
    {
        $talk = $this->talk()->wait('PT59M')->press(Size::Big)->wait('PT59M');
        $talk->assertAsked(new AskAddress(7, Size::Big));
        $talk->wait('PT1M')->assertResult(new Abandoned());
    }

    #[Test]
    public function aLongSilenceBringsAllTheReminders(): void
    {
        $talk = $this->talk()->wait('P1M')->assertResult(new Abandoned());

        $this->assertCount(2, $talk->messages());
    }

    #[Test]
    public function aButtonThatIsNotThereCannotBePressed(): void
    {
        $this->expectExceptionObject(new LogicException(AskAddress::class . ' has no button "Big".'));
        $this->talk()->press(Size::Big)->press(Size::Big);
    }

    #[Test]
    public function anEventNobodyWaitsForIsAnError(): void
    {
        $this->expectExceptionObject(
            new LogicException(AskSize::class . ' does not wait for ' . OrderPaid::class . '.'),
        );
        $this->talk()->signal(new OrderPaid(1));
    }

    #[Test]
    public function whatIsOverDoesNotGoOn(): void
    {
        $this->expectExceptionObject(new LogicException('The talk is over.'));
        $this->talk()->press(Size::Big)->say('The Moon')->say('Main street');
    }

    #[Test]
    public function theMapIsReadFromTheTypes(): void
    {
        $map = Talk::with(new PizzaScenario())->scenarios()->map(PizzaScenario::class);

        $this->assertSame('pizza', $map->name);
        $this->assertEquals(new Way(PizzaStart::class, null, AskSize::class), $map->ways[0]);
        $this->assertSame(
            <<<'EOD'
                stateDiagram-v2
                    [*] --> AskSize: PizzaStart
                    AskSize --> AskAddress: Size
                    AskSize --> Abandoned: Silence
                    AskAddress --> OutOfArea: text
                    AskAddress --> WaitPayment: text
                    AskAddress --> Abandoned: Silence
                    WaitPayment --> Ordered: OrderPaid
                    Abandoned --> [*]
                    OutOfArea --> [*]
                    Ordered --> [*]

                EOD,
            $map->toMermaid(),
        );
    }

    /**
     * What is on the site and in the specification is what the code does.
     */
    #[Test]
    public function theMapOfTheSpecificationIsTheSame(): void
    {
        $specification = (string) file_get_contents(__DIR__ . '/../../docs/specification.md');
        preg_match('~```mermaid\\n(.*?)```~s', $specification, $match);
        preg_match_all('~^ +(\\S+ --> \\S+.*)$~m', $match[1] ?? '', $lines);
        $expected = str_replace(': текст', ': text', $lines[1]);
        $map = Talk::with(new PizzaScenario())->scenarios()->map(PizzaScenario::class)->toMermaid();

        $this->assertGreaterThan(5, count($expected));

        foreach ($expected as $line) {
            $this->assertStringContainsString($line, $map);
        }

        $this->assertSame(count($expected), substr_count($map, '-->'));
    }

    private function talk(): Talk
    {
        return Talk::with(new PizzaScenario())->start(new PizzaStart(7));
    }
}
