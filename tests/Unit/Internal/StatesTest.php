<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Internal;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Exceptions\DataException;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Internal\Frame;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Pizza\OutOfArea;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * @internal
 */
final class StatesTest extends TestCase
{
    #[Test]
    public function aStateComesBackTheSame(): void
    {
        $state = new State([
            new Frame(PricesScenario::class, new AskPrices([10.0]), [new AskPrices([]), new AskPrices([0.1])]),
            new Frame(PricesScenario::class, new AskPrices([])),
        ]);
        $json = $this->states()->dump($state);
        $copy = $this->states()->make($json);

        $this->assertEquals($state, $copy);
        $step = $copy->frames[0]->step;
        $this->assertInstanceOf(AskPrices::class, $step);
        $this->assertSame([10.0], $step->prices, 'a float in a list is still a float');
        $this->assertStringNotContainsString('AskPrices', $json, 'classes may be renamed');
    }

    /**
     * @param class-string<Throwable> $exception
     */
    #[Test]
    #[DataProvider('provideABrokenStateIsAnErrorCases')]
    public function aBrokenStateIsAnError(string $json, string $exception): void
    {
        $this->expectException($exception);
        $this->states()->make($json);
    }

    /**
     * @return iterable<string, array{string, class-string<Throwable>}>
     */
    public static function provideABrokenStateIsAnErrorCases(): iterable
    {
        yield 'empty' => ['[]', DataException::class];

        yield 'not a list' => ['1', DataException::class];

        yield 'no step' => ['[{"scenario":"prices","step":null,"history":[]}]', DataException::class];

        yield 'a scenario that is no more' => ['[{"scenario":"old","step":null,"history":[]}]', UnknownNameException::class];

        yield 'a step that is no more' => [
            '[{"scenario":"prices","step":{"name":"old","data":[]},"history":[]}]',
            UnknownNameException::class,
        ];
    }

    /**
     * The step has moved to another scenario: there is no method that would take an answer.
     */
    #[Test]
    public function aStepOfAnotherScenarioIsAnError(): void
    {
        $states = new States((new Scenarios([PricesScenario::class, PizzaScenario::class]))->catalog);

        $this->expectException(DataException::class);
        $this->expectExceptionMessage('does not know the step');
        $states->make('[{"scenario":"pizza","step":{"name":"prices.ask","data":{"prices":[]}},"history":[]}]');
    }

    #[Test]
    public function aResultOfAnotherScenarioHasNoName(): void
    {
        $this->expectException(UnknownNameException::class);
        $this->states()->dumpResult(new OutOfArea('The Moon'));
    }

    private function states(): States
    {
        return new States((new Scenarios([PricesScenario::class]))->catalog);
    }
}

final readonly class PricesStart
{
}

#[Step('prices.ask')]
final readonly class AskPrices implements StepInterface
{
    /**
     * @param list<float> $prices
     */
    public function __construct(public array $prices)
    {
    }

    public function message(): Message
    {
        return Message::text('And the next?');
    }
}

#[Scenario('prices')]
final readonly class PricesScenario
{
    public function start(PricesStart $start): AskPrices
    {
        return new AskPrices([]);
    }

    public function price(AskPrices $step, float $price): AskPrices|PricesStart
    {
        return $price > 0 ? new AskPrices([...$step->prices, $price]) : new PricesStart();
    }
}
