<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Exceptions\DeadOptionException;
use EugeneErg\Dialogs\Exceptions\TooManyScenariosException;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Input\Unfinished;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Message\Phrase;
use EugeneErg\Dialogs\Question;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Transition\Back;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;
use EugeneErg\Dialogs\Turn;
use LogicException;
use ReflectionClass;

use function array_slice;
use function count;
use function in_array;
use function is_callable;
use function is_object;

/**
 * Moves a dialog: a state and an input give the next state. It knows no storage, no network and no time.
 *
 * @internal
 */
final readonly class Machine
{
    private const int MAX_SCENARIOS = 10;

    private Translator $translator;

    public function __construct(private Scenarios $scenarios, TextsInterface|null $texts)
    {
        $this->translator = new Translator($texts);
    }

    /**
     * The answers of a step as the person sees them.
     *
     * @return list<Option>
     */
    public function options(StepInterface $step, Turn $turn): array
    {
        return $this->translator->options($step->message(), $turn);
    }

    public function findSeen(Option $option, StepInterface $step, Turn $turn): Option|null
    {
        return Answers::findSeen($option, $step->message()->options, $this->options($step, $turn));
    }

    public function start(object $start, Turn $turn): Advance
    {
        return $this->go([], $start, $turn);
    }

    /**
     * @param Option $option as the person has seen it; the scenario could change since then
     */
    public function press(State $state, Option $option, Turn $turn): Advance
    {
        $known = $this->findSeen($option, $state->step(), $turn);

        return $known === null
            ? $this->unclear($state, $option->label, $turn)
            : $this->call($state, Answers::typeOf($known), Answers::fromOption($known), $turn);
    }

    /**
     * What to ask an interpreter about a message.
     *
     * @param list<object> $parts
     *
     * @return Question|null null when the message is an answer by itself, or the step wants no guesses
     */
    public function unclearQuestion(State $state, array $parts, string $text, Turn $turn): Question|null
    {
        $step = $state->step();
        $inputs = $this->inputs($state);

        if (trim($text) === '' || $this->has($step, ExactAnswer::class) || $this->has($step, Sensitive::class)) {
            return null;
        }

        foreach ($parts as $part) {
            foreach ($part instanceof Text ? [] : $inputs as $input) {
                if ($part instanceof $input) {
                    return null;
                }
            }
        }

        return Answers::fromText($text, $inputs, $this->options($step, $turn)) === null ? $this->question($state, $turn) : null;
    }

    public function isAnswer(State $state, string $text, Turn $turn): bool
    {
        return Answers::fromText($text, $this->inputs($state), $this->options($state->step(), $turn)) !== null;
    }

    /**
     * @return Question|null null when nothing written can be an answer
     */
    public function question(State $state, Turn $turn): Question|null
    {
        $step = $state->step();
        $message = $this->translator->message($step->message(), $turn);
        $schema = Schemas::of($this->inputs($state), $message->options);

        return $schema === null ? null : new Question(
            (string) array_search($step::class, $this->scenarios->catalog->steps, true),
            $message->plain(),
            array_map(static fn (Option $option): string => $option->label, $message->options),
            $schema,
        );
    }

    /**
     * @param list<object> $parts of a message: the first that the step waits for, else the text
     */
    public function receive(State $state, array $parts, Turn $turn): Advance
    {
        $text = '';

        foreach ($parts as $part) {
            if ($part instanceof Text) {
                $text = $part->value;

                continue;
            }

            if ($part instanceof Files && $text === '') {
                $text = $part->caption;
            }

            $advance = $this->send($state, $part, $turn);

            if ($advance !== null) {
                return $advance;
            }
        }

        $answer = Answers::fromText($text, $this->inputs($state), $this->options($state->step(), $turn));

        return $answer === null
            ? $this->unclear($state, $text, $turn)
            : $this->call($state, $answer[0], $answer[1], $turn);
    }

    /**
     * An event of the application, silence and the like.
     *
     * @return Advance|null null when the current step does not wait for it
     */
    public function send(State $state, object $input, Turn $turn): Advance|null
    {
        $inputs = $this->inputs($state);

        if (in_array($input::class, $inputs, true)) {
            return $this->call($state, $input::class, $input, $turn);
        }

        foreach ($inputs as $type) {
            if ($input instanceof $type) {
                return $this->call($state, $type, $input, $turn);
            }
        }

        return null;
    }

    /**
     * Asks the current question again.
     */
    public function repeat(State $state, Turn $turn): Advance
    {
        return $this->go($state->frames, new Repeat(), $turn);
    }

    /**
     * Ends the current scenario without a result. The one that has called it may go on.
     */
    public function close(State $state, CloseReason $reason, Turn $turn): Advance
    {
        $frames = $state->frames;

        while (count($frames) > 1) {
            array_pop($frames);
            $frame = $this->last($frames);

            if ($this->hasMethod($frame, Unfinished::class)) {
                return $this->go($frames, $this->answer($frame, Unfinished::class, new Unfinished($reason), $turn), $turn);
            }
        }

        return new Advance(null, null, reason: $reason);
    }

    /**
     * @param class-string $attribute
     */
    private function has(StepInterface $step, string $attribute): bool
    {
        return (new ReflectionClass($step))->getAttributes($attribute) !== [];
    }

    private function hasMethod(Frame $frame, string $input): bool
    {
        return $frame->step !== null
            && isset($this->blueprint($frame->scenario)->methods[$frame->step::class][$input]);
    }

    /**
     * @return list<string>
     */
    private function inputs(State $state): array
    {
        return $this->blueprint($state->top()->scenario)->inputs($state->step()::class);
    }

    private function unclear(State $state, string $text, Turn $turn): Advance
    {
        return in_array(Unclear::class, $this->inputs($state), true)
            ? $this->call($state, Unclear::class, new Unclear($text), $turn)
            : $this->go($state->frames, new Repeat(), $turn);
    }

    private function call(State $state, string $type, mixed $input, Turn $turn): Advance
    {
        return $this->go($state->frames, $this->answer($state->top(), $type, $input, $turn), $turn);
    }

    /**
     * @param list<Frame> $frames
     */
    private function go(array $frames, object $next, Turn $turn): Advance
    {
        $note = '';
        $path = [];

        $through = [];

        while (true) {
            $through[] = $next::class;

            if ($next instanceof Repeat) {
                $note = $next->note === '' ? $note : $next->note;
                $step = $this->last($frames)->step;

                if ($step instanceof StepInterface) {
                    return $this->ask($frames, $step, $note, $through, $turn);
                }

                $next = $step instanceof SubdialogInterface
                    ? $step->start()
                    : throw new LogicException('There is nothing to repeat at the start.');
                $frames[] = $this->enter($next, $path);
                $next = $this->begin($next, $turn);
            } elseif ($next instanceof Pass) {
                return new Advance(null, new State($frames === [] ? throw new LogicException('Nothing to pass.') : $frames), isPassed: true);
            } elseif ($next instanceof Back) {
                $back = $this->last($frames)->back();

                if ($back !== null || count($frames) === 1) {
                    $frames = $this->replace($frames, $back ?? $this->last($frames));
                    $next = new Repeat();
                } else {
                    array_pop($frames);
                }
            } elseif ($next instanceof ResultInterface) {
                array_pop($frames);

                if ($frames === []) {
                    $message = $next->message();
                    $option = $message->options[0] ?? null;

                    if ($option !== null) {
                        throw new DeadOptionException($next::class, $option->label, 'an answer to the last words');
                    }

                    $said = $message === null ? null : $this->translator->message($message, $turn);

                    return new Advance($said, null, $next, CloseReason::Finished, through: $through);
                }

                $next = $this->answer($this->last($frames), $next::class, $next, $turn);
            } elseif ($next instanceof StepInterface || $next instanceof SubdialogInterface) {
                $frames = $this->replace($frames, $this->last($frames)->to($next));
                $next = new Repeat();
            } else {
                $frames = $this->replace($frames, $this->enter($next, $path));
                $next = $this->begin($next, $turn);
            }
        }
    }

    /**
     * @param list<Frame> $frames
     * @param list<class-string> $through
     */
    private function ask(array $frames, StepInterface $step, Phrase|string $note, array $through, Turn $turn): Advance
    {
        $message = $step->message();
        $state = $frames === [] ? throw new LogicException('The dialog has not started.') : new State($frames);
        $inputs = $this->inputs($state);

        foreach ($message->options as $option) {
            if (!in_array(Answers::typeOf($option), $inputs, true)) {
                throw new DeadOptionException($step::class, $option->label, Answers::typeOf($option));
            }
        }

        return new Advance($this->translator->message($message->withNote($note), $turn), $state, through: $through);
    }

    /**
     * @param list<class-string> $path the scenarios started by one input, to stop those that go round
     */
    private function enter(object $start, array &$path): Frame
    {
        $path[] = $start::class;

        if (count($path) > self::MAX_SCENARIOS) {
            throw new TooManyScenariosException($path);
        }

        return new Frame($this->scenarioOf($start));
    }

    private function begin(object $start, Turn $turn): object
    {
        $scenario = $this->scenarioOf($start);

        return $this->invoke($scenario, $this->blueprint($scenario)->startMethod, $start, $turn);
    }

    private function answer(Frame $frame, string $type, mixed $input, Turn $turn): object
    {
        $step = $frame->step ?? throw new LogicException('The scenario has not started.');
        $method = $this->blueprint($frame->scenario)->methods[$step::class][$type]
            ?? throw new LogicException($frame->scenario . ' has no method for ' . $type . ' at ' . $step::class . '.');

        return $this->invoke($frame->scenario, $method, $step, $input, $turn);
    }

    /**
     * The turn is always given: PHP drops an argument that a method does not take.
     *
     * @param class-string $scenario
     */
    private function invoke(string $scenario, string $method, mixed ...$arguments): object
    {
        $callable = [$this->scenarios->make($scenario), $method];
        $next = is_callable($callable) ? $callable(...$arguments) : null;

        return is_object($next) ? $next : throw new LogicException($scenario . '::' . $method . '() gave no object.');
    }

    /**
     * @return class-string
     */
    private function scenarioOf(object $start): string
    {
        return $this->scenarios->catalog->starts[$start::class]
            ?? throw new UnknownNameException('start', $start::class);
    }

    private function blueprint(string $scenario): Blueprint
    {
        return $this->scenarios->catalog->blueprints[$scenario]
            ?? throw new UnknownNameException('scenario', $scenario);
    }

    /**
     * @param list<Frame> $frames
     *
     * @return non-empty-list<Frame>
     */
    private function replace(array $frames, Frame $last): array
    {
        return [...array_slice($frames, 0, -1), $last];
    }

    /**
     * @param list<Frame> $frames
     */
    private function last(array $frames): Frame
    {
        return $frames[count($frames) - 1] ?? throw new LogicException('The dialog has not started.');
    }
}
