<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use Closure;
use EugeneErg\Dialogs\Exceptions\InvalidScenariosException;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use EugeneErg\Dialogs\Internal\Catalog;
use EugeneErg\Dialogs\Internal\Compiler;
use EugeneErg\Dialogs\Map\ScenarioMap;
use EugeneErg\Dialogs\Map\Way;
use UnexpectedValueException;

/**
 * All the scenarios of an application. They are read and checked here, and created when a dialog comes to them.
 */
final readonly class Scenarios
{
    /**
     * @internal
     */
    public Catalog $catalog;

    /**
     * @param list<class-string> $classes
     * @param (Closure(class-string): object)|null $factory gives a scenario by its class, a container for example;
     *                                                      without it scenarios are made by "new"
     *
     * @throws InvalidScenariosException
     */
    public function __construct(array $classes, private Closure|null $factory = null)
    {
        $this->catalog = Compiler::compile($classes);
    }

    /**
     * @param class-string $scenario
     */
    public function map(string $scenario): ScenarioMap
    {
        $blueprint = $this->catalog->blueprints[$scenario] ?? throw new UnknownNameException('scenario', $scenario);
        $ways = [];

        foreach ($blueprint->returns[$blueprint->startMethod] as $to) {
            $ways[] = new Way($blueprint->start, null, $to);
        }

        foreach ($blueprint->methods as $step => $inputs) {
            foreach ($inputs as $input => $method) {
                foreach ($blueprint->returns[$method] as $to) {
                    $ways[] = new Way($step, $input, $to);
                }
            }
        }

        return new ScenarioMap($blueprint->name, $blueprint->start, $ways);
    }

    /**
     * @internal
     *
     * @param class-string $class
     */
    public function make(string $class): object
    {
        $scenario = $this->factory === null ? new $class() : ($this->factory)($class);

        return $scenario instanceof $class
            ? $scenario
            : throw new UnexpectedValueException('The factory gave ' . $scenario::class . ' instead of ' . $class . '.');
    }
}
