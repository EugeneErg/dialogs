<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Testing;

use DomainException;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Testing\Explorer;
use EugeneErg\Dialogs\Tests\Support\Booking\BookingScenario;
use EugeneErg\Dialogs\Tests\Support\Booking\BookingStart;
use EugeneErg\Dialogs\Tests\Support\Booking\PhoneScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\OrderPaid;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaStart;
use EugeneErg\Dialogs\Tests\Support\Pizza\WaitPayment;
use EugeneErg\Dialogs\Tests\Support\Survey\AskWord;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyScenario;
use EugeneErg\Dialogs\Tests\Support\Survey\SurveyStart;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class ExplorerTest extends TestCase
{
    #[Test]
    public function aGoodScenarioHasNoProblems(): void
    {
        $found = Explorer::of(new PizzaScenario())
            ->answers(AskAddress::class, 'Main street, 1', 'The Moon')
            ->answers(WaitPayment::class, new OrderPaid(700))
            ->explore(new PizzaStart(7));

        $this->assertSame([], $found->problems());
        $this->assertTrue($found->isWhole);
        $this->assertSame(
            ['pizza.size', 'pizza.address', 'pizza.payment', 'pizza.out-of-area', 'pizza.ordered'],
            array_keys($found->messages),
        );
        $this->assertSame(
            ['A pizza of 30 cm. Where to?', 'A pizza of 40 cm. Where to?'],
            array_map(static fn (Message $message): string => $message->plain(), $found->messages['pizza.address']),
        );
    }

    #[Test]
    public function innerScenariosAreWalkedToo(): void
    {
        $this->assertSame([], Explorer::of(new BookingScenario(), new PhoneScenario())->explore(new BookingStart())->problems());
    }

    #[Test]
    public function whatIsNotGivenIsAskedFor(): void
    {
        $found = Explorer::of(new PizzaScenario())->answers(AskAddress::class, 'Main street')->explore(new PizzaStart(7));

        $this->assertSame([WaitPayment::class . ' waits for ' . OrderPaid::class . ': give one by answers()'], $found->unanswered);
        $this->assertCount(2, $found->unreached, 'neither the order nor the refusal');
        $this->assertStringContainsString('never ends with', $found->unreached[0]);
    }

    #[Test]
    public function mistakesAreFound(): void
    {
        $found = Explorer::of(new TrapScenario())->explore(new TrapStart());

        $this->assertSame(
            ['TrapStart → [Break]: DomainException: broken', 'TrapStart → [Round] → "text": DomainException: text'],
            $found->failures,
        );
        $this->assertSame(['there is no way from ' . AskRound::class . ' to any end'], $found->circles);
        $this->assertSame([TrapScenario::class . ' never comes to ' . AskNever::class], $found->unreached);
    }

    #[Test]
    public function theLookInChannelsIsTold(): void
    {
        $found = Explorer::of(new TrapScenario())
            ->channel('sms', new Limits(160, 0, 0, 1, false, false, false, false))
            ->channel('small', new Limits(text: 20, caption: 0, buttons: 3))
            ->explore(new TrapStart());

        $this->assertSame(['sms cannot send the files of "trap.round"'], $found->unsendable);
        $this->assertSame([
            'sms: the answers of "trap.menu" are a numbered list',
            'sms: the links of "trap.menu" are in the text',
            'small: the links of "trap.menu" are in the text',
            'small: "trap.menu" goes in 2 messages',
            'small: "trap.round" goes in 2 messages',
        ], $found->changes);
    }

    /**
     * Good answers are given, and a bad one is still tried.
     */
    #[Test]
    public function whatIsUnclearIsTriedToo(): void
    {
        $found = Explorer::of(new NumberScenario())->answers(AskNumber::class, '5')->explore(new NumberStart());

        $this->assertSame(['NumberStart → "???": DomainException: ???'], $found->failures);
    }

    #[Test]
    public function anEndlessScenarioIsStopped(): void
    {
        $found = Explorer::of(new SurveyScenario())->answers(AskWord::class, 'one', 'stop')->atMost(10)->explore(new SurveyStart());

        $this->assertFalse($found->isWhole);
        $this->assertSame([], $found->problems());
    }
}

final readonly class TrapStart
{
}

#[Step('trap.menu')]
final readonly class AskTrap implements StepInterface
{
    public function message(): Message
    {
        return Message::text('Where to?')
            ->choices(new Option('end', 'End'), new Option('break', 'Break'), new Option('round', 'Round'))
            ->link('The rules of it all', 'https://a.b/c');
    }
}

#[Step('trap.round')]
final readonly class AskRound implements StepInterface
{
    public function __construct(public bool $isEven = false)
    {
    }

    public function message(): Message
    {
        return Message::text('Round')->attach(Attachment::image('/var/round.png'));
    }
}

#[Step('trap.never')]
final readonly class AskNever implements StepInterface
{
    public function message(): Message
    {
        return Message::text('Never');
    }
}

#[Result('trap.end')]
final readonly class End implements ResultInterface
{
    public function message(): Message|null
    {
        return null;
    }
}

#[Scenario('trap')]
final readonly class TrapScenario
{
    public function start(TrapStart $start): AskTrap
    {
        return new AskTrap();
    }

    public function menu(AskTrap $step, Choice $choice): AskRound|End
    {
        return match ($choice->value) {
            'break' => throw new DomainException('broken'),
            'round' => new AskRound(),
            default => new End(),
        };
    }

    public function round(AskRound $step, int|string $answer): AskNever|AskRound
    {
        return match ($answer) {
            'text' => throw new DomainException('text'),
            // somebody has thought it possible
            'never' => new AskNever(),
            default => new AskRound(!$step->isEven),
        };
    }

    public function never(AskNever $step, Unclear $answer): End
    {
        return new End();
    }
}

final readonly class NumberStart
{
}

#[Step('number')]
final readonly class AskNumber implements StepInterface
{
    public function message(): Message
    {
        return Message::text('Number?');
    }
}

#[Scenario('number')]
final readonly class NumberScenario
{
    public function start(NumberStart $start): AskNumber
    {
        return new AskNumber();
    }

    public function number(AskNumber $step, int $number): End
    {
        return new End();
    }

    public function other(AskNumber $step, Unclear $answer): End
    {
        throw new DomainException($answer->text);
    }
}
