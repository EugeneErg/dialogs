<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use BackedEnum;
use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Internal\Advance;
use EugeneErg\Dialogs\Internal\Machine;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Turn;
use LogicException;
use PHPUnit\Framework\Assert;
use ReflectionClass;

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

    /**
     * @var list<Message>
     */
    private array $messages = [];

    private DateTimeImmutable $now;

    private DateTimeImmutable $askedAt;

    private int $reminders = 0;

    private readonly Machine $machine;

    private readonly States $states;

    private function __construct(private readonly Scenarios $scenarios)
    {
        $this->machine = new Machine($scenarios);
        $this->states = new States($scenarios->catalog);
        $this->now = $this->askedAt = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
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

    public function start(object $start): self
    {
        if ($this->state !== null || $this->result !== null) {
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

        return $this->take($this->machine->receive($this->current(), $parts, $this->turn($parts)));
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
     * The person says nothing for this long; the reminders come in their time.
     */
    public function wait(string $interval): self
    {
        $until = $this->now->add(new DateInterval($interval));

        while ($this->state !== null) {
            $state = $this->current();
            $due = $this->nextReminder($state->step());

            if ($due === null || $due > $until) {
                break;
            }

            $this->now = $due;
            $number = ++$this->reminders;
            $askedAt = $this->askedAt;
            $advance = $this->machine->send($state, new Silence($number), $this->turn())
                ?? throw new LogicException('There is no method for Silence.');
            $this->take($advance);

            // the same question asked again does not start the count anew
            if (!$advance->isMoveFrom($state)) {
                $this->askedAt = $askedAt;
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
        Assert::assertNull($this->result, 'The talk is over.');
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
    private function turn(array|null $parts = null): Turn
    {
        $chat = new Chat('talk', '1');

        return new Turn('talk', $chat, '1', $this->now, $parts === null ? null : new Incoming(
            $chat,
            (string) (count($this->messages) + 1),
            '1',
            $this->now,
            $parts,
        ));
    }

    private function take(Advance $advance): self
    {
        if ($advance->message !== null) {
            $this->messages[] = $advance->message;
        }

        $this->state = $advance->state === null ? null : $this->states->dump($advance->state);
        $this->result = $advance->result === null ? null : $this->states->dumpResult($advance->result);
        $this->askedAt = $this->now;
        $this->reminders = 0;

        return $this;
    }

    private function current(): State
    {
        return $this->states->make($this->state ?? throw new LogicException(
            $this->result === null ? 'The talk has not started.' : 'The talk is over.',
        ));
    }

    private function nextReminder(StepInterface $step): DateTimeImmutable|null
    {
        $attribute = (new ReflectionClass($step))->getAttributes(RemindAfter::class)[0] ?? null;
        $interval = $attribute?->newInstance()->intervals[$this->reminders] ?? null;

        return $interval === null ? null : $this->askedAt->add(new DateInterval($interval));
    }
}
