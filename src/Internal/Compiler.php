<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use BackedEnum;
use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\ExactAnswer;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;
use EugeneErg\Dialogs\Exceptions\InvalidScenariosException;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Undelivered;
use EugeneErg\Dialogs\Input\Unfinished;
use EugeneErg\Dialogs\Transition\Back;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;
use EugeneErg\Dialogs\Turn;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use Throwable;

use function count;
use function in_array;
use function sprintf;

/**
 * Reads the methods of scenarios and finds what cannot work, before any person does.
 *
 * @internal
 */
final class Compiler
{
    /**
     * @var list<string>
     */
    private array $problems = [];

    /**
     * @var array<class-string, Blueprint>
     */
    private array $blueprints = [];

    /**
     * @var array<class-string, class-string>
     */
    private array $starts = [];

    /**
     * @var array<string, array<string, class-string>> by the kind and the name
     */
    private array $names = ['scenario' => [], 'step' => [], 'result' => []];

    /**
     * @param list<string> $classes
     *
     * @throws InvalidScenariosException
     */
    public static function compile(array $classes): Catalog
    {
        $compiler = new self();

        foreach (array_unique($classes) as $class) {
            $compiler->read($class);
        }

        foreach ($compiler->blueprints as $blueprint) {
            $compiler->check($blueprint);
        }

        $problems = array_values(array_unique($compiler->problems));

        return $problems === []
            ? new Catalog(
                $compiler->blueprints,
                $compiler->starts,
                $compiler->names['scenario'],
                $compiler->names['step'],
                $compiler->names['result'],
            )
            : throw new InvalidScenariosException($problems);
    }

    private function read(string $class): void
    {
        if (!class_exists($class)) {
            $this->problems[] = sprintf('%s is not a class', $class);

            return;
        }

        $reflection = new ReflectionClass($class);
        $name = $this->register('scenario', $reflection, Scenario::class);
        $start = null;
        $methods = [];
        $returns = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isConstructor()) {
                continue;
            }

            $where = sprintf('%s::%s()', $class, $method->getName());
            $parameters = $this->withoutTurn($method->getParameters());
            $from = Types::of(($parameters[0] ?? null)?->getType());
            $targets = Types::of($method->getReturnType());

            if ($from === [] || $targets === []) {
                $this->problems[] = sprintf('%s must take a start or a step and say by its type what comes next', $where);

                continue;
            }

            $returns[$method->getName()] = $this->readTargets($targets, $where);

            if (!$this->isStep($from[0])) {
                if ($start !== null || count($from) > 1 || count($parameters) > 1 || !class_exists($from[0])) {
                    $this->problems[] = $start === null
                        ? sprintf('%s: a start is one class, and the method takes nothing else but Turn', $where)
                        : sprintf('%s: the scenario already starts by %s()', $where, $start[1]);
                } else {
                    $start = [$from[0], $method->getName()];
                }

                continue;
            }

            $inputs = Types::of(($parameters[1] ?? null)?->getType());

            if ($inputs === [] || count($parameters) > 2) {
                $this->problems[] = sprintf('%s must take a step, one input with a type and, if it needs, Turn', $where);

                continue;
            }

            if (in_array(Pass::class, $targets, true) && !$this->isFromPerson($from, $inputs)) {
                $this->problems[] = sprintf('%s: only a message of a person can be passed', $where);
            }

            foreach ($from as $step) {
                if (!$this->isStep($step)) {
                    $this->problems[] = sprintf('%s: %s is not a step', $where, $step);

                    continue;
                }

                foreach ($inputs as $input) {
                    $this->checkInput($input, $where);

                    if (isset($methods[$step][$input])) {
                        $this->problems[] = sprintf(
                            '%s: %s at %s is already taken by %s()',
                            $where,
                            $input,
                            $step,
                            $methods[$step][$input],
                        );
                    }

                    $methods[$step][$input] = $method->getName();
                }
            }
        }

        if ($start === null) {
            $this->problems[] = sprintf('%s has no method that takes a start', $class);

            return;
        }

        if (isset($this->starts[$start[0]])) {
            $this->problems[] = sprintf('%s starts both %s and %s', $start[0], $this->starts[$start[0]], $class);
        }

        array_push($this->problems, ...Records::problems($start[0]));
        $this->starts[$start[0]] = $class;
        $this->blueprints[$class] = new Blueprint($class, $name, $start[0], $start[1], $methods, $returns);
    }

    /**
     * @param list<ReflectionParameter> $parameters
     *
     * @return list<ReflectionParameter>
     */
    private function withoutTurn(array $parameters): array
    {
        $last = array_pop($parameters);

        return $last === null || Types::of($last->getType()) === [Turn::class] ? $parameters : [...$parameters, $last];
    }

    /**
     * @param list<string> $targets
     *
     * @return list<class-string>
     */
    private function readTargets(array $targets, string $where): array
    {
        $classes = [];

        foreach ($targets as $target) {
            if (!class_exists($target) || !(new ReflectionClass($target))->isInstantiable()) {
                $this->problems[] = sprintf('%s: from "%s" one cannot tell what comes next', $where, $target);
            } else {
                $classes[] = $target;
            }
        }

        return $classes;
    }

    /**
     * @param list<string> $steps
     * @param list<string> $inputs
     */
    private function isFromPerson(array $steps, array $inputs): bool
    {
        foreach ($steps as $step) {
            if (is_a($step, SubdialogInterface::class, true)) {
                return false;
            }
        }

        return array_intersect($inputs, [Silence::class, Undelivered::class]) === [];
    }

    private function checkInput(string $input, string $where): void
    {
        $isRead = in_array($input, ['string', 'int', 'float'], true)
            || (enum_exists($input) ? is_a($input, BackedEnum::class, true) : class_exists($input) || interface_exists($input));

        if (!$isRead) {
            $this->problems[] = sprintf('%s: an answer cannot be "%s"', $where, $input);
        }
    }

    /**
     * What is seen only when all the scenarios are read.
     */
    private function check(Blueprint $blueprint): void
    {
        $steps = array_keys($blueprint->methods);

        foreach ($blueprint->returns as $method => $targets) {
            $where = sprintf('%s::%s()', $blueprint->class, $method);

            foreach ($targets as $target) {
                if ($this->isStep($target)) {
                    $steps[] = $target;
                } elseif (is_a($target, ResultInterface::class, true)) {
                    $this->register('result', new ReflectionClass($target), Result::class);
                    array_push($this->problems, ...Records::problems($target));

                    foreach (Records::unforgettable($target) as $field) {
                        $this->problems[] = sprintf('%s::$%s is Sensitive: give it a default or let it be null', $target, $field);
                    }
                } elseif (in_array($target, [Repeat::class, Back::class, Pass::class], true)) {
                    if ($method === $blueprint->startMethod) {
                        $this->problems[] = sprintf('%s: at the start there is nothing to repeat', $where);
                    }
                } elseif (!isset($this->starts[$target])) {
                    $this->problems[] = sprintf('%s: %s is no step, no result and starts no scenario', $where, $target);
                }
            }
        }

        foreach (array_unique($steps) as $step) {
            $this->checkStep($blueprint, $step);
        }
    }

    /**
     * @param class-string $step
     */
    private function checkStep(Blueprint $blueprint, string $step): void
    {
        $reflection = new ReflectionClass($step);
        $this->register('step', $reflection, Step::class);
        array_push($this->problems, ...Records::problems($step));

        if (is_a($step, SubdialogInterface::class, true)) {
            $this->checkSubdialog($blueprint, $step);

            return;
        }

        $leaves = false;

        foreach ($blueprint->methods[$step] ?? [] as $method) {
            $leaves = $leaves || array_diff($blueprint->returns[$method], [$step, Repeat::class, Pass::class]) !== [];
        }

        if (!$leaves) {
            $this->problems[] = sprintf('%s: there is no way out of %s', $blueprint->class, $step);
        }

        $this->checkReminders($blueprint, $step, $reflection);

        if ($reflection->getAttributes(ExactAnswer::class) !== [] && in_array('string', $blueprint->inputs($step), true)) {
            $this->problems[] = sprintf('%s: %s wants an exact answer, and the scenario takes any text', $blueprint->class, $step);
        }
    }

    /**
     * @param class-string $step
     */
    private function checkSubdialog(Blueprint $blueprint, string $step): void
    {
        $results = [];

        foreach (Types::of((new ReflectionMethod($step, 'start'))->getReturnType()) as $start) {
            if (isset($this->starts[$start])) {
                array_push($results, ...$this->results($this->starts[$start]));
            } else {
                $this->problems[] = sprintf('%s::start(): "%s" starts no scenario', $step, $start);

                return;
            }
        }

        $inputs = $blueprint->inputs($step);

        foreach (array_diff($results, $inputs) as $result) {
            $this->problems[] = sprintf('%s: %s may end with %s, and there is no method for it', $blueprint->class, $step, $result);
        }

        foreach (array_diff($inputs, $results, [Unfinished::class]) as $input) {
            $this->problems[] = sprintf('%s: %s never gives %s', $blueprint->class, $step, $input);
        }
    }

    /**
     * What a scenario may end with, and those it hands a person over to.
     *
     * @param class-string $scenario
     * @param list<class-string> $seen
     *
     * @return list<class-string>
     */
    private function results(string $scenario, array $seen = []): array
    {
        $results = [];

        if (in_array($scenario, $seen, true) || !isset($this->blueprints[$scenario])) {
            return [];
        }

        foreach ($this->blueprints[$scenario]->targets() as $target) {
            if (is_a($target, ResultInterface::class, true)) {
                $results[] = $target;
            } elseif (isset($this->starts[$target])) {
                array_push($results, ...$this->results($this->starts[$target], [...$seen, $scenario]));
            }
        }

        return array_values(array_unique($results));
    }

    /**
     * @param ReflectionClass<object> $step
     */
    private function checkReminders(Blueprint $blueprint, string $class, ReflectionClass $step): void
    {
        $intervals = ($step->getAttributes(RemindAfter::class)[0] ?? null)?->newInstance()->intervals ?? [];
        $hasMethod = isset($blueprint->methods[$class][Silence::class]);

        if ($hasMethod !== ($intervals !== [])) {
            $this->problems[] = $hasMethod
                ? sprintf('%s has a method for Silence, but no RemindAfter: it will never be called', $class)
                : sprintf('%s: %s has RemindAfter, but there is no method for Silence', $blueprint->class, $class);
        }

        $last = $zero = new DateTimeImmutable('@0');

        foreach ($intervals as $interval) {
            try {
                $moment = $zero->add(new DateInterval($interval));
            } catch (Throwable) {
                $moment = $zero;
            }

            if ($moment <= $last) {
                $this->problems[] = sprintf('%s: RemindAfter wants intervals that grow, "%s" does not', $class, $interval);
            }

            $last = $moment;
        }
    }

    /**
     * @phpstan-assert-if-true class-string<StepInterface|SubdialogInterface> $class
     */
    private function isStep(string $class): bool
    {
        return is_a($class, StepInterface::class, true) || is_a($class, SubdialogInterface::class, true);
    }

    /**
     * @param ReflectionClass<object> $class
     * @param class-string<Result|Scenario|Step> $attribute
     */
    private function register(string $kind, ReflectionClass $class, string $attribute): string
    {
        $attributes = ($class->getAttributes($attribute)[0] ?? null)?->newInstance();
        $name = $attributes->name ?? '';

        if ($name === '') {
            $this->problems[] = sprintf('%s has no name: add the attribute %s', $class->getName(), $attribute);

            return '';
        }

        foreach ([$name, ...$attributes->was ?? []] as $each) {
            $owner = $this->names[$kind][$each] ??= $class->getName();

            if ($owner !== $class->getName()) {
                $this->problems[] = sprintf('The %s "%s" is both %s and %s', $kind, $each, $owner, $class->getName());
            }
        }

        return $name;
    }
}
