<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\DialogStatus;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Exceptions\TooManySwitchesException;
use EugeneErg\Dialogs\IncomingMessage;
use EugeneErg\Dialogs\Outbox\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\Scenarios;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Start;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\FrozenClock;
use EugeneErg\Dialogs\Tests\Support\InMemoryStorage;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskAddress;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;
use EugeneErg\Dialogs\Tests\Support\Pizza\Bye;
use EugeneErg\Dialogs\Tests\Support\Pizza\LoopScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaRouter;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use EugeneErg\Dialogs\Tests\Support\Pizza\SupportScenario;
use EugeneErg\Dialogs\Tests\Support\RecordingScenario;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A whole bot that takes orders for pizza.
 *
 * @internal
 */
final class EngineTest extends TestCase
{
    private FrozenClock $clock;

    private InMemoryStorage $storage;

    private FakeChannel $channel;

    private Engine $engine;

    private Outbox $outbox;

    private RecordingScenario $recorder;

    private int $messages = 0;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->storage = new InMemoryStorage();
        $this->channel = new FakeChannel();
        $this->recorder = new RecordingScenario();
        $scenarios = new Scenarios([
            'pizza' => new PizzaScenario(),
            'support' => new SupportScenario(),
            'loop' => new LoopScenario(),
            'record' => $this->recorder,
        ]);
        $this->engine = new Engine($scenarios, $this->storage, new PizzaRouter(), $this->clock);
        $this->outbox = new Outbox($this->storage, $scenarios, ['telegram' => $this->channel], $this->clock);
    }

    #[Test]
    public function anOrderFromTheFirstWordToTheLast(): void
    {
        $this->assertSame(OutcomeStatus::Asked, $this->say('/order')->status);
        $this->assertEquals(new AskSize(), $this->channel->last());

        $this->assertSame(OutcomeStatus::Asked, $this->say('huge')->status);
        $this->assertEquals(new AskSize(again: true), $this->channel->last());

        $this->say('40');
        $this->assertEquals(['7', new AskAddress('40'), 'in-3'], $this->channel->sent[2]);

        $outcome = $this->say('Main street, 1');
        $this->assertSame(OutcomeStatus::Finished, $outcome->status);
        $this->assertSame(DialogStatus::Finished, $outcome->dialog?->status);
        $this->assertSame(
            ['size' => '40', 'address' => 'Main street, 1', 'context' => ['source' => 'command']],
            $outcome->dialog->result,
        );
        $this->assertEquals(['7', new Bye(), 'in-4'], $this->channel->sent[3]);

        $this->assertSame(OutcomeStatus::Ignored, $this->say('thanks')->status);
        $this->assertCount(4, $this->channel->sent);
    }

    #[Test]
    public function aMessageThatComesTwiceIsHandledOnce(): void
    {
        $this->say('/order');
        $this->say('40', id: 'same');

        $this->assertSame(OutcomeStatus::Duplicate, $this->say('40', id: 'same')->status);
        $this->assertCount(2, $this->channel->sent);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('40', id: 'same', address: '8')->status);
    }

    #[Test]
    public function aFailureChangesNothingAndTheMessageCanComeAgain(): void
    {
        $this->say('/order');
        $before = $this->storage->dialogs;

        try {
            $this->say('fail', id: 'again');
            $this->fail('The scenario must fail.');
        } catch (RuntimeException) {
            $this->assertEquals($before, $this->storage->dialogs);
        }

        $this->assertSame(OutcomeStatus::Asked, $this->say('40', id: 'again')->status);
    }

    #[Test]
    public function aCommandCancelsTheOtherDialogs(): void
    {
        $first = $this->say('/order')->dialog;
        $this->say('/cancel');

        $this->assertSame(DialogStatus::Cancelled, $this->dialog($first)->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('40')->status);
    }

    #[Test]
    public function parallelDialogsWaitForEachOther(): void
    {
        $first = $this->say('/order')->dialog;
        $second = $this->say('/more')->dialog;

        $this->assertSame($second?->id, $this->say('40')->dialog?->id);
        $this->assertSame($first?->id, $this->say('30', replyTo: 'out-1')->dialog?->id);
        $this->assertSame($first?->id, $this->say('First street')->dialog?->id);
        $this->assertSame($second?->id, $this->say('Second street')->dialog?->id);
        $this->assertSame('40', $this->dialog($second)->result['size'] ?? null);
    }

    #[Test]
    public function anAnswerToAnEarlierStepGoesToThatStep(): void
    {
        $this->say('/order');
        $this->say('40');
        $this->say('30', replyTo: 'out-1');

        $this->assertEquals(new AskAddress('30'), $this->channel->last());
        $this->assertSame('30', $this->say('Main street, 1')->dialog->result['size'] ?? null);
    }

    #[Test]
    public function aScenarioIsToldWhetherTheStepIsCurrent(): void
    {
        $this->say('/record');
        $this->say('to the first question');
        $this->say('to the second question');
        $this->say('to the first question again', replyTo: 'out-1');
        $turns = $this->recorder->turns;

        $this->assertEquals([new AskSize(), true, new AskSize()], [$turns[0]->step, $turns[0]->isCurrent, $turns[0]->current]);
        $this->assertEquals(
            [new AskAddress('40'), true, new AskAddress('40')],
            [$turns[1]->step, $turns[1]->isCurrent, $turns[1]->current],
        );
        $this->assertEquals(
            [new AskSize(), false, new AskAddress('40')],
            [$turns[2]->step, $turns[2]->isCurrent, $turns[2]->current],
        );
    }

    #[Test]
    public function aReplyToAClosedDialogGoesToTheActiveOne(): void
    {
        $this->say('/order');
        $second = $this->say('/order')->dialog;

        $this->assertSame($second?->id, $this->say('40', replyTo: 'out-1')->dialog?->id);
        $this->assertSame($second?->id, $this->say('Main street, 1', replyTo: 'unknown')->dialog?->id);
    }

    #[Test]
    public function aForgottenDialogTakesOnlyReplies(): void
    {
        $dialog = $this->say('/order')->dialog;
        $this->clock->move('+1 day');

        $this->assertSame(OutcomeStatus::Ignored, $this->say('40')->status);
        $this->assertSame($dialog?->id, $this->say('40', replyTo: 'out-1')->dialog?->id);
    }

    #[Test]
    public function aScenarioHandsOverToAnother(): void
    {
        $pizza = $this->say('pizza')->dialog;
        $outcome = $this->say('human');

        $this->assertSame(DialogStatus::Switched, $this->dialog($pizza)->status);
        $this->assertSame('support', $outcome->dialog?->scenario);
        $this->assertSame(['from' => 'pizza'], $outcome->dialog->result);
    }

    #[Test]
    public function scenariosDoNotSwitchForever(): void
    {
        $this->expectException(TooManySwitchesException::class);
        $this->say('/loop');
    }

    #[Test]
    public function aDialogIsStartedByTheApplication(): void
    {
        $outcome = $this->engine->start(new Chat('telegram', '7'), new Start('pizza', ['source' => 'site']));
        $this->outbox->deliver();

        $this->assertSame(OutcomeStatus::Asked, $outcome->status);
        $this->say('30');
        $this->assertSame(
            ['size' => '30', 'address' => 'Main street, 1', 'context' => ['source' => 'site']],
            $this->say('Main street, 1')->dialog?->result,
        );
    }

    #[Test]
    public function dialogsOfDifferentChatsDoNotMix(): void
    {
        $this->say('/order');

        $this->assertSame(OutcomeStatus::Ignored, $this->say('40', address: '8')->status);
        $this->assertSame(OutcomeStatus::Ignored, $this->say('40', replyTo: 'out-1', address: '8')->status);
    }

    #[Test]
    public function anUnknownTransitionIsAnError(): void
    {
        $scenario = $this->createStub(ScenarioInterface::class);
        $scenario->method('start')->willReturn(new class() implements Transition {});
        $engine = new Engine(new Scenarios(['x' => $scenario]), $this->storage, new PizzaRouter(), $this->clock);

        $this->expectException(LogicException::class);
        $engine->start(new Chat('telegram', '7'), new Start('x'));
    }

    #[Test]
    public function aLostQuestionIsAnError(): void
    {
        $this->say('/order');
        $this->storage->outgoing = [];

        $this->expectException(LogicException::class);
        $this->say('40');
    }

    private function say(
        string $text,
        string|null $id = null,
        string|null $replyTo = null,
        string $address = '7',
    ): Outcome {
        ++$this->messages;
        $chat = new Chat('telegram', $address);
        $outcome = $this->engine->receive(
            new IncomingMessage($chat, $id ?? 'in-' . $this->messages, $this->clock->now(), $text, $replyTo),
        );
        $this->outbox->deliver($chat);

        return $outcome;
    }

    private function dialog(Dialog|null $dialog): Dialog
    {
        return $this->storage->dialogs[$dialog->id ?? ''];
    }
}
