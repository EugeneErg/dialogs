<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

use EugeneErg\Dialogs\Exceptions\UnknownScenarioException;
use EugeneErg\Dialogs\Exceptions\UnknownStepException;

/**
 * The scenarios of an application by their names.
 */
final readonly class Scenarios
{
    /**
     * @param array<string, ScenarioInterface> $scenarios
     */
    public function __construct(private array $scenarios)
    {
    }

    public function get(string $name): ScenarioInterface
    {
        return $this->scenarios[$name] ?? throw new UnknownScenarioException($name);
    }

    public function stepName(string $scenario, StepInterface $step): string
    {
        $name = array_search($step::class, $this->get($scenario)::steps(), true);

        return $name === false ? throw new UnknownStepException($scenario, $step::class) : $name;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function makeStep(string $scenario, string $step, array $data): StepInterface
    {
        $class = $this->get($scenario)::steps()[$step] ?? throw new UnknownStepException($scenario, $step);

        return $class::fromArray($data);
    }
}
