<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Testing;

use Closure;
use DomainException;
use EugeneErg\Dialogs\Question;
use EugeneErg\Dialogs\Testing\Line;
use EugeneErg\Dialogs\Testing\PlayerInterface;
use EugeneErg\Dialogs\Testing\Rehearsal;
use EugeneErg\Dialogs\Tests\Support\FakeInterpreter;
use EugeneErg\Dialogs\Tests\Support\Pay\Paid;
use EugeneErg\Dialogs\Tests\Support\Pay\PayScenario;
use EugeneErg\Dialogs\Tests\Support\Pay\PayStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\Ordered;
use EugeneErg\Dialogs\Tests\Support\Pizza\OrderPaid;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\WaitPayment;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyScenario;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyStart;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;

/**
 * @internal
 */
final class RehearsalTest extends TestCase
{
    #[Test]
    public function aPlayerComesToTheEnd(): void
    {
        $recording = Rehearsal::of(new PizzaScenario())
            ->event(WaitPayment::class, new OrderPaid(700))
            ->play($this->player('40 cm', "Main street, 1 o'clock"), new PizzaStart(7));

        $this->assertEquals(new Ordered(700), $recording->result);
        $this->assertNull($recording->stuckAt);
        $this->assertSame(
            <<<'EOD'
                What size?
                [30 cm] [40 cm]
                — 40 cm
                A pizza of 40 cm. Where to?
                — Main street, 1 o'clock
                Waiting for the payment
                Paid, we are cooking!
                EOD,
            $recording->toText(),
        );
        $this->assertSame(
            <<<'EOD'
                $talk
                    ->say('40 cm')
                    ->say('Main street, 1 o\'clock');
                EOD,
            $recording->toTest(),
        );
    }

    #[Test]
    public function aWallIsFound(): void
    {
        $asked = 0;
        $recording = Rehearsal::of(new PayScenario())->play($this->playerBy(static function () use (&$asked): string {
            ++$asked;

            return 'a lot';
        }), new PayStart());

        $this->assertSame('pay.amount', $recording->stuckAt);
        $this->assertSame(3, $asked);
        $this->assertNull($recording->result);
    }

    #[Test]
    public function aPlayerMayLeave(): void
    {
        $this->assertSame('pay.consent', Rehearsal::of(new PayScenario())->play($this->player('5'), new PayStart())->stuckAt);
    }

    #[Test]
    public function anEndlessTalkIsStopped(): void
    {
        $recording = Rehearsal::of(new SurveyScenario())->play($this->playerBy(static fn (): string => 'word'), new SurveyStart(), 10);

        $this->assertSame('survey.word', $recording->stuckAt);
        $this->assertCount(10, array_filter($recording->lines, static fn (Line $line): bool => $line->isPerson));
    }

    #[Test]
    public function anExceptionIsAFinding(): void
    {
        $scenario = new SurveyScenario(static fn (string $word) => $word === 'bad' ? throw new DomainException('bad') : null);
        $recording = Rehearsal::of($scenario)->play($this->player('good', 'bad'), new SurveyStart());

        $this->assertSame('bad', $recording->exception?->getMessage());
        $this->assertSame("\$talk\n    ->say('good')\n    ->say('bad');", $recording->toTest());
    }

    /**
     * One model speaks, another understands, and the scenario is still in charge.
     */
    #[Test]
    public function aPlayerMeetsAnInterpreter(): void
    {
        $interpreter = new FakeInterpreter(static fn (string $text): string|null => $text === 'five hundred' ? '500' : null);
        $recording = Rehearsal::of(new PayScenario())->interpreter($interpreter)
            ->play($this->player('five hundred', 'why not', 'Pay'), new PayStart());

        $this->assertEquals(new Paid(500), $recording->result);
        $this->assertCount(1, $interpreter->asked);
    }

    #[Test]
    public function aPlayerSeesTheQuestionAndTheTalk(): void
    {
        $seen = [];
        Rehearsal::of(new PayScenario())->play($this->playerBy(
            static function (Question $question, array $talk) use (&$seen): string|null {
                $seen[] = [$question->text, $question->labels, count($talk)];

                return count($seen) === 1 ? '5' : null;
            },
        ), new PayStart());

        $this->assertSame([['How much?', [], 1], ['Pay 5?', ['Pay', 'Cancel'], 3]], $seen);
    }

    private function player(string ...$answers): PlayerInterface
    {
        return $this->playerBy(static function () use (&$answers): string|null {
            return array_shift($answers);
        });
    }

    /**
     * @param Closure(Question, list<Line>): (string|null) $answer
     */
    private function playerBy(Closure $answer): PlayerInterface
    {
        return new class($answer) implements PlayerInterface {
            /**
             * @param Closure(Question, list<Line>): (string|null) $answer
             */
            public function __construct(private readonly Closure $answer)
            {
            }

            public function answer(Question $question, array $talk): string|null
            {
                return ($this->answer)($question, $talk);
            }
        };
    }
}
