<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use BackedEnum;
use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\InterpreterInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Input\Undelivered;
use EugeneErg\Dialogs\Internal\Advance;
use EugeneErg\Dialogs\Internal\Machine;
use EugeneErg\Dialogs\Internal\Reminders;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Question;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Turn;
use LogicException;
use PHPUnit\Framework\Assert;

use function count;
use function sprintf;

/**
 * A talk with a scenario without a messenger and a database, for tests. Between any two answers the dialog goes through
 * JSON, as it would through a storage: what does not survive it is seen here.
 */
final class Talk
{
    private string|null $state = null;

    private string|null $result = null;

    private CloseReason|null $reason = null;

    private bool $isPassed = false;

    private InterpreterInterface|null $interpreter = null;

    /**
     * @var list<Message>
     */
    private array $messages = [];

    private DateTimeImmutable $now;

    /**
     * Or asked.
     */
    private DateTimeImmutable $remindedAt;

    private int $reminders = 0;

    private string|null $language = null;

    private Machine $machine;

    private readonly States $states;

    private function __construct(private readonly Scenarios $scenarios)
    {
        $this->machine = new Machine($scenarios, new Keys());
        $this->states = new States($scenarios->catalog);
        $this->now = $this->remindedAt = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
    }

    /**
     * @param object ...$scenarios the scenario to test, and those it calls
     */
    public static function with(object ...$scenarios): self
    {
        $byClass = [];

        foreach ($scenarios as $scenario) {
            $byClass[$scenario::class] = $scenario;
        }

        return new self(new Scenarios(
            array_keys($byClass),
            static fn (string $class): object => $byClass[$class] ?? throw new UnknownNameException('scenario', $class),
        ));
    }

    public function scenarios(): Scenarios
    {
        return $this->scenarios;
    }

    /**
     * Understands what is no answer by itself, as Engine does.
     */
    public function interpreter(InterpreterInterface $interpreter): self
    {
        $this->interpreter = $interpreter;

        return $this;
    }

    /**
     * Real texts, instead of the keys.
     *
     * @param string|null $language of the person
     */
    public function texts(TextsInterface $texts, string|null $language = null): self
    {
        $this->machine = new Machine($this->scenarios, $texts);
        $this->language = $language;

        return $this;
    }

    public function isGoing(): bool
    {
        return $this->state !== null;
    }

    /**
     * What is asked now.
     *
     * @return Question|null null when nothing written can be an answer
     */
    public function question(): Question|null
    {
        return $this->machine->question($this->current(), $this->turn());
    }

    public function stepName(): string
    {
        return $this->states->nameOf($this->step());
    }

    public function start(object $start): self
    {
        if ($this->state !== null || $this->reason !== null) {
            throw new LogicException('The talk has started already.');
        }

        return $this->take($this->machine->start($start, $this->turn()));
    }

    /**
     * Presses a button of the last question.
     *
     * @param BackedEnum|string $answer a case, or the value of an Option
     */
    public function press(BackedEnum|string $answer): self
    {
        $state = $this->current();

        foreach ($state->step()->message()->options as $option) {
            $isPressed = $answer instanceof BackedEnum
                ? $option->enum === $answer::class && $option->value === (string) $answer->value
                : $option->enum === null && $option->value === $answer;

            if ($isPressed) {
                return $this->take($this->machine->press($state, $option, $this->turn([])));
            }
        }

        throw new LogicException(sprintf(
            '%s has no button "%s".',
            $state->step()::class,
            $answer instanceof BackedEnum ? $answer->name : $answer,
        ));
    }

    public function say(string $text): self
    {
        return $this->send(new Text($text));
    }

    /**
     * Sends a message of parts, such as those of the application.
     */
    public function send(object ...$parts): self
    {
        $parts = array_values($parts);
        $state = $this->current();
        $turn = $this->turn($parts);
        $text = $turn->message?->text() ?? '';
        $question = $this->interpreter === null ? null : $this->machine->unclearQuestion($state, $parts, $text, $turn);
        $understood = $question === null ? null : $this->interpreter->understand($question, $text);

        if ($understood === null || !$this->machine->isAnswer($state, $understood, $turn)) {
            return $this->take($this->machine->receive($state, $parts, $turn));
        }

        return $this->take($this->machine->receive($state, [new Text($understood)], $this->turn($parts, $understood)));
    }

    /**
     * An event of the application comes.
     */
    public function signal(object $event): self
    {
        $state = $this->current();

        return $this->take($this->machine->send($state, $event, $this->turn()) ?? throw new LogicException(
            sprintf('%s does not wait for %s.', $state->step()::class, $event::class),
        ));
    }

    /**
     * The person answers a question that has been passed: presses its button or replies to it.
     *
     * @param BackedEnum|Choice|string|null $answer a case, a Choice for an Option, a text
     */
    public function answerPassed(StepInterface $step, BackedEnum|Choice|string|null $answer): self
    {
        $advance = $this->machine->send($this->current(), new Stale($step, $answer), $this->turn([]));

        return $advance === null ? $this : $this->take($advance);
    }

    /**
     * The last question has not come to the person.
     */
    public function undelivered(Reason $reason = Reason::Blocked): self
    {
        $state = $this->current();

        return $this->take(
            $this->machine->send($state, new Undelivered($reason), $this->turn())
                ?? $this->machine->close($state, CloseReason::Undelivered, $this->turn()),
        );
    }

    /**
     * The person says nothing for this long; the reminders come in their time.
     */
    public function wait(string $interval): self
    {
        $until = $this->now->add(new DateInterval($interval));

        while ($this->state !== null) {
            $state = $this->current();
            $due = Reminders::next($state->step(), $this->reminders, $this->remindedAt);

            if ($due === null || $due > $until) {
                break;
            }

            $this->now = $due;
            $number = $this->reminders + 1;
            $advance = $this->machine->send($state, new Silence($number), $this->turn())
                ?? throw new LogicException('There is no method for Silence.');
            $this->take($advance);

            // the same question asked again does not start the count anew
            if (!$advance->isMoveFrom($state)) {
                $this->reminders = $number;
            }
        }

        $this->now = $until;

        return $this;
    }

    /**
     * @return list<Message> all that has been said to the person
     */
    public function messages(): array
    {
        return $this->messages;
    }

    /**
     * The question that waits for an answer.
     */
    public function step(): StepInterface
    {
        return $this->current()->step();
    }

    public function result(): ResultInterface|null
    {
        return $this->result === null ? null : $this->states->makeResult($this->result);
    }

    public function assertAsked(StepInterface $step): self
    {
        Assert::assertNull($this->reason, 'The talk is over.');
        Assert::assertEquals($step, $this->step());

        return $this;
    }

    public function assertResult(ResultInterface $result): self
    {
        Assert::assertNotNull($this->result, 'The talk is not over.');
        Assert::assertEquals($result, $this->result());

        return $this;
    }

    /**
     * The talk has ended without a result.
     */
    public function assertClosed(CloseReason $reason): self
    {
        Assert::assertNull($this->result, 'The talk has a result.');
        Assert::assertSame($reason, $this->reason);

        return $this;
    }

    /**
     * The scenario has given Pass to the last message.
     */
    public function assertPassed(): self
    {
        Assert::assertTrue($this->isPassed, 'The message was taken.');

        return $this;
    }

    /**
     * In the last message.
     */
    public function assertSaid(string $text): self
    {
        $last = $this->messages[array_key_last($this->messages) ?? 0] ?? null;
        Assert::assertStringContainsString($text, $last?->plain() ?? '');

        return $this;
    }

    /**
     * @param list<object>|null $parts of a message, when it is the person who moves the talk
     */
    private function turn(array|null $parts = null, string|null $understood = null): Turn
    {
        $chat = new Chat('talk', '1');

        return new Turn('talk', $chat, '1', $this->now, $parts === null ? null : new Incoming(
            $chat,
            (string) (count($this->messages) + 1),
            '1',
            $this->now,
            $parts,
        ), understood: $understood, language: $this->language);
    }

    private function take(Advance $advance): self
    {
        $this->isPassed = $advance->isPassed;

        if ($advance->isPassed) {
            return $this;
        }

        if ($advance->message !== null) {
            $this->messages[] = $advance->message;
        }

        $this->state = $advance->state === null ? null : $this->states->dump($advance->state);
        $this->result = $advance->result === null ? null : $this->states->dumpResult($advance->result);
        $this->reason = $advance->reason;
        $this->remindedAt = $this->now;
        $this->reminders = 0;

        return $this;
    }

    private function current(): State
    {
        return $this->states->make($this->state ?? throw new LogicException(
            $this->reason === null ? 'The talk has not started.' : 'The talk is over.',
        ));
    }
}
