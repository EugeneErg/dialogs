<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\ParsedInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Input\Undelivered;
use EugeneErg\Dialogs\Internal\Advance;
use EugeneErg\Dialogs\Internal\Frame;
use EugeneErg\Dialogs\Internal\Layout;
use EugeneErg\Dialogs\Internal\Machine;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Transition\Back;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;
use EugeneErg\Dialogs\Turn;
use ReflectionClass;
use Throwable;

use function count;
use function in_array;
use function is_string;
use function sprintf;

/**
 * Walks through scenarios by itself: presses every button of every question, writes what it is given, is silent, does not
 * get messages. Finds what a person would find first.
 *
 * It calls the methods of scenarios many times: give the scenarios stubs, not a real shop.
 */
final class Explorer
{
    /**
     * @var array<class-string, list<object|string>> by steps
     */
    private array $answers = [];

    /**
     * @var array<string, Limits>
     */
    private array $limits = [];

    private int $most = 2000;

    private string|null $language = null;

    private function __construct(
        private readonly Scenarios $scenarios,
        private Machine $machine,
        private readonly States $states,
    ) {
    }

    public static function of(object ...$scenarios): self
    {
        $byClass = [];

        foreach ($scenarios as $scenario) {
            $byClass[$scenario::class] = $scenario;
        }

        $all = new Scenarios(
            array_keys($byClass),
            static fn (string $class): object => $byClass[$class] ?? throw new UnknownNameException('scenario', $class),
        );

        return new self($all, new Machine($all, new Keys()), new States($all->catalog));
    }

    /**
     * What comes by itself.
     */
    private static function isKnown(string $input): bool
    {
        return in_array($input, [Choice::class, Silence::class, Undelivered::class, Stale::class, Unclear::class], true)
            || is_a($input, BackedEnum::class, true);
    }

    /**
     * @param list<object|string> $given
     */
    private static function isGiven(string $input, array $given): bool
    {
        foreach ($given as $answer) {
            $isIt = is_string($answer)
                ? is_a($input, ParsedInterface::class, true) && $input::parse($answer) !== null
                : $answer instanceof $input;

            if ($isIt) {
                return true;
            }
        }

        return false;
    }

    private static function short(object $object): string
    {
        return substr((string) strrchr('\\' . $object::class, '\\'), 1);
    }

    /**
     * What to answer at a step besides its buttons: good addresses and bad ones, files, events of the application.
     *
     * @param class-string<StepInterface> $step
     * @param object|string ...$answers strings are written, objects are sent as parts of a message or as events
     */
    public function answers(string $step, object|string ...$answers): self
    {
        $this->answers[$step] = [...$this->answers[$step] ?? [], ...array_values($answers)];

        return $this;
    }

    /**
     * Real texts, instead of the keys. Let them throw on a key they do not know: every phrase is said here, and those that
     * are forgotten will be among the failures. Explore each language by itself.
     *
     * @param string|null $language of the person
     */
    public function texts(TextsInterface $texts, string|null $language = null): self
    {
        $this->machine = new Machine($this->scenarios, $texts);
        $this->language = $language;

        return $this;
    }

    /**
     * Tells how the messages will look in a channel.
     */
    public function channel(string $name, Limits $limits): self
    {
        $this->limits[$name] = $limits;

        return $this;
    }

    /**
     * For scenarios that gather a list there is no end of states.
     */
    public function atMost(int $states): self
    {
        $this->most = $states;

        return $this;
    }

    public function explore(object ...$starts): Exploration
    {
        $failures = $messages = $unanswered = $reached = [];
        $ways = [];
        $queue = [];
        $states = [];
        $isWhole = true;

        $take = function (string $from, string $path, Closure $move) use (
            &$failures,
            &$messages,
            &$reached,
            &$ways,
            &$queue,
            &$states,
            &$isWhole,
        ): void {
            try {
                $advance = $move();
            } catch (Throwable $exception) {
                $text = $exception::class . ': ' . $exception->getMessage();
                $place = $from === '' ? '' : $this->states->make($from)->step()::class;
                $failures[$place . $text] ??= $path . ': ' . $text;

                return;
            }

            if (!$advance instanceof Advance || $advance->isPassed) {
                return;
            }

            foreach ($advance->through as $class) {
                $reached[$class] = true;
            }

            $said = $advance->result ?? $advance->state?->step();

            if ($said !== null && $advance->message !== null) {
                $same = $messages[$this->states->nameOf($said)] ?? [];

                if (!in_array($advance->message, $same, false)) {
                    $messages[$this->states->nameOf($said)][] = $advance->message;
                }
            }

            $to = $advance->state === null ? '' : $this->key($advance->state);

            if ($advance->reason !== CloseReason::Undelivered) {
                $ways[$to][$from] = true;
            }

            if ($advance->state === null || isset($queue[$to])) {
                return;
            }

            if (count($queue) >= $this->most) {
                $isWhole = false;

                return;
            }

            $queue[$to] = $path;
            $states[] = $to;
        };

        foreach ($starts as $start) {
            $take('', self::short($start), fn (): Advance => $this->machine->start($start, $this->turn()));
        }

        for ($number = 0; $number < count($states); ++$number) {
            $json = $states[$number];
            $path = $queue[$json];
            $state = $this->states->make($json);

            foreach ($this->moves($state, $unanswered) as $name => $move) {
                $take($json, $path . ' → ' . $name, $move);
            }
        }

        [$unsendable, $changes] = $this->look($messages);

        return new Exploration(
            array_values($failures),
            $this->unreached($reached),
            array_values(array_unique($unanswered)),
            $isWhole ? $this->circles($states, $ways) : [],
            $unsendable,
            $changes,
            $messages,
            $isWhole,
        );
    }

    /**
     * Two states are the same when the person sees the same and would come back to the same: with all the history there
     * would be no end of them.
     */
    private function key(State $state): string
    {
        return $this->states->dump(new State(array_map(
            static fn (Frame $frame): Frame => $frame->withHistory(1),
            $state->frames,
        )));
    }

    /**
     * @param list<string> $unanswered
     *
     * @return array<string, Closure(): (Advance|null)>
     */
    private function moves(State $state, array &$unanswered): array
    {
        $step = $state->step();
        $inputs = $this->scenarios->catalog->blueprints[$state->top()->scenario]->inputs($step::class);
        $given = $this->answers[$step::class] ?? [];
        $isWritten = array_filter($given, is_string(...)) !== [];
        $moves = [];

        foreach ($this->machine->options($step, $this->turn()) as $option) {
            $moves['[' . $option->label . ']'] = fn (): Advance => $this->machine->press($state, $option, $this->turn([]));
        }

        foreach ($inputs as $input) {
            $sample = match ($input) {
                'string' => 'text',
                'int' => '1',
                'float' => '1.5',
                DateTimeImmutable::class => '2030-12-31',
                Unclear::class => in_array('string', $inputs, true) ? null : '???',
                default => null,
            };

            if ($sample !== null) {
                $given = $isWritten && $input !== Unclear::class ? $given : [...$given, $sample];
            } elseif (!self::isKnown($input) && !self::isGiven($input, $given)) {
                $unanswered[] = sprintf('%s waits for %s: give one by answers()', $step::class, $input);
            }
        }

        foreach ($given as $answer) {
            if (is_string($answer)) {
                $parts = [new Text($answer)];
                $moves['"' . $answer . '"'] = fn (): Advance => $this->machine->receive($state, $parts, $this->turn($parts));
            } else {
                $moves[self::short($answer) . (isset($moves[self::short($answer)]) ? ' ' . count($moves) : '')]
                    = fn (): Advance|null => $this->machine->send($state, $answer, $this->turn([$answer]));
            }
        }

        $reminders = ((new ReflectionClass($step))->getAttributes(RemindAfter::class)[0] ?? null)?->newInstance()->intervals ?? [];

        foreach (array_keys($reminders) as $number) {
            $moves['silence ' . ($number + 1)] = fn (): Advance|null => $this->machine->send(
                $state,
                new Silence($number + 1),
                $this->turn(),
            );
        }

        foreach (Reason::cases() as $reason) {
            $moves['undelivered, ' . $reason->value] = fn (): Advance => $this->machine->send(
                $state,
                new Undelivered($reason),
                $this->turn(),
            ) ?? $this->machine->close($state, CloseReason::Undelivered, $this->turn());
        }

        return $moves;
    }

    /**
     * @param array<class-string, true> $reached
     *
     * @return list<string>
     */
    private function unreached(array $reached): array
    {
        $unreached = [];

        foreach ($this->scenarios->catalog->blueprints as $blueprint) {
            foreach ([...$blueprint->targets(), ...array_keys($blueprint->methods)] as $target) {
                $isPlace = !in_array($target, [Repeat::class, Back::class, Pass::class], true)
                    && !isset($this->scenarios->catalog->starts[$target]);

                if ($isPlace && !isset($reached[$target])) {
                    // the results of an inner scenario are heard by the outer one
                    $unreached[] = is_a($target, ResultInterface::class, true)
                        ? sprintf('%s never ends with %s', $blueprint->class, $target)
                        : sprintf('%s never comes to %s', $blueprint->class, $target);
                }
            }
        }

        return array_values(array_unique($unreached));
    }

    /**
     * From where no way leads to an end. That the messenger may fail is not a way out.
     *
     * @param list<string> $states
     * @param array<string, array<string, true>> $ways from where, by where to
     *
     * @return list<string>
     */
    private function circles(array $states, array $ways): array
    {
        $good = ['' => true];

        for ($queue = ['']; $queue !== [];) {
            foreach (array_keys($ways[array_shift($queue)] ?? []) as $from) {
                if (!isset($good[$from])) {
                    $good[$from] = true;
                    $queue[] = $from;
                }
            }
        }

        $circles = [];

        foreach ($states as $state) {
            if (!isset($good[$state])) {
                $circles[] = sprintf('there is no way from %s to any end', $this->states->make($state)->step()::class);
            }
        }

        return array_values(array_unique($circles));
    }

    /**
     * @param array<string, list<Message>> $messages
     *
     * @return array{list<string>, list<string>}
     */
    private function look(array $messages): array
    {
        $unsendable = $changes = [];

        foreach ($this->limits as $channel => $limits) {
            foreach ($messages as $name => $variants) {
                foreach ($variants as $message) {
                    $parts = Layout::of($message, $limits, str_repeat('0', 24), $name, null);

                    if ($parts === null) {
                        $unsendable[] = sprintf('%s cannot send the files of "%s"', $channel, $name);

                        continue;
                    }

                    $last = $parts[count($parts) - 1];
                    $links = count(array_filter($last->buttons, static fn ($button): bool => $button->url !== null));

                    if (count($message->options) > count($last->buttons) - $links) {
                        $changes[] = sprintf('%s: the answers of "%s" are a numbered list', $channel, $name);
                    }

                    if (count($message->links) > $links) {
                        $changes[] = sprintf('%s: the links of "%s" are in the text', $channel, $name);
                    }

                    if (count($parts) > 1) {
                        $changes[] = sprintf('%s: "%s" goes in %d messages', $channel, $name, count($parts));
                    }
                }
            }
        }

        return [array_values(array_unique($unsendable)), array_values(array_unique($changes))];
    }

    /**
     * @param list<object>|null $parts of a message, when it is the person who moves the dialog
     */
    private function turn(array|null $parts = null): Turn
    {
        $chat = new Chat('explorer', '1');
        $now = new DateTimeImmutable('2026-01-01 00:00:00 UTC');

        return new Turn('explorer', $chat, '1', $now, $parts === null ? null : new Incoming($chat, '1', '1', $now, $parts), language: $this->language);
    }
}
