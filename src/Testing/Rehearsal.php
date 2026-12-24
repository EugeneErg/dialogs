<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use EugeneErg\Dialogs\Contracts\InterpreterInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use Throwable;

use function array_slice;
use function count;

/**
 * Lets a player talk to a scenario. It finds where people stumble, not whether the code is right: a model answers in
 * another way every time, so it has no place in CI. Turn what it finds into a test by Recording::toTest().
 */
final class Rehearsal
{
    /**
     * The same question so many times in a row is a wall.
     */
    private const int WALL = 4;

    private InterpreterInterface|null $interpreter = null;

    /**
     * @var array<class-string, object>
     */
    private array $events = [];

    /**
     * @param list<object> $scenarios
     */
    private function __construct(private readonly array $scenarios)
    {
    }

    /**
     * @param object ...$scenarios over stubs: the player will order a lot of pizza
     */
    public static function of(object ...$scenarios): self
    {
        return new self(array_values($scenarios));
    }

    /**
     * To see both together: the one who speaks and the one who understands.
     */
    public function interpreter(InterpreterInterface $interpreter): self
    {
        $this->interpreter = $interpreter;

        return $this;
    }

    /**
     * What the application does at a step where there is nothing to answer: paid, for example.
     *
     * @param class-string<StepInterface> $step
     */
    public function event(string $step, object $event): self
    {
        $this->events[$step] = $event;

        return $this;
    }

    /**
     * @param int $most answers of the player
     */
    public function play(PlayerInterface $player, object $start, int $most = 50): Recording
    {
        $talk = Talk::with(...$this->scenarios);

        if ($this->interpreter !== null) {
            $talk->interpreter($this->interpreter);
        }

        $lines = [];
        $seen = 0;
        $wall = 0;
        $before = null;
        $exception = null;

        try {
            $talk->start($start);

            for ($answers = 0; $talk->isGoing();) {
                $lines = [...$lines, ...$this->said($talk->messages(), $seen)];
                $step = $talk->step();
                // two objects are never the same, two questions may be
                $asked = serialize($step);
                $wall = $before === $asked ? $wall + 1 : 1;
                $before = $asked;

                if (isset($this->events[$step::class])) {
                    $talk->signal($this->events[$step::class]);

                    continue;
                }

                $question = $talk->question();
                $answer = $question === null || $wall >= self::WALL || $answers >= $most
                    ? null
                    : $player->answer($question, $lines);

                if ($answer === null) {
                    return new Recording($lines, null, $talk->stepName(), null);
                }

                $lines[] = new Line(true, $answer);
                ++$answers;
                $talk->say($answer);
            }
        } catch (Throwable $exception) {
            // it is a finding too
        }

        return new Recording([...$lines, ...$this->said($talk->messages(), $seen)], $talk->result(), null, $exception);
    }

    /**
     * @param list<Message> $messages
     *
     * @return list<Line>
     */
    private function said(array $messages, int &$seen): array
    {
        $lines = [];

        foreach (array_slice($messages, $seen) as $message) {
            $labels = array_map(static fn ($option): string => '[' . $option->label . ']', $message->options);
            $lines[] = new Line(false, $message->plain() . ($labels === [] ? '' : "\n" . implode(' ', $labels)));
        }

        $seen = count($messages);

        return $lines;
    }
}
