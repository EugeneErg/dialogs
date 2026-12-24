<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Attributes\Sensitive;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\SubdialogInterface;
use EugeneErg\Dialogs\Exceptions\DataException;
use EugeneErg\Dialogs\Exceptions\UnknownNameException;
use ReflectionClass;

use function is_array;
use function is_string;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Writes states and results as JSON: names from the attributes, never those of classes.
 *
 * @internal
 */
final readonly class States
{
    public function __construct(private Catalog $catalog)
    {
    }

    public function dump(State $state): string
    {
        $frames = [];

        foreach ($state->frames as $frame) {
            $frames[] = [
                'scenario' => $this->catalog->blueprints[$frame->scenario]->name,
                'step' => $frame->step === null ? null : $this->dumpNamed($frame->step, $this->catalog->steps),
                'history' => array_map(
                    fn (object $step): array => $this->dumpNamed($step, $this->catalog->steps),
                    $frame->history,
                ),
            ];
        }

        return $this->encode($frames);
    }

    public function make(string $json): State
    {
        $frames = [];

        foreach ($this->decode($json) as $frame) {
            if (!is_array($frame) || !is_string($frame['scenario'] ?? null) || !is_array($frame['history'] ?? null)) {
                throw new DataException('The stored state is broken.');
            }

            $history = [];

            foreach ($frame['history'] as $step) {
                $history[] = $this->makeStep($step);
            }

            $scenario = $this->catalog->scenarios[$frame['scenario']]
                ?? throw new UnknownNameException('scenario', $frame['scenario']);
            $step = $this->makeStep($frame['step'] ?? null);

            if (!isset($this->catalog->blueprints[$scenario]->methods[$step::class])) {
                throw new DataException($scenario . ' does not know the step ' . $step::class . ' of its old dialog.');
            }

            $frames[] = new Frame($scenario, $step, $history);
        }

        return $frames === [] ? throw new DataException('The stored state is empty.') : new State($frames);
    }

    public function dumpResult(ResultInterface $result): string
    {
        return $this->encode(['data' => (object) Records::dumpKept($result)] + $this->dumpNamed($result, $this->catalog->results));
    }

    public function makeResult(string $json): ResultInterface
    {
        $result = $this->makeNamed($this->decode($json), 'result', $this->catalog->results);

        return $result instanceof ResultInterface ? $result : throw new DataException('The stored result is broken.');
    }

    /**
     * What has said a message, to know it when the person answers later.
     */
    public function dumpSource(ResultInterface|StepInterface $source): string
    {
        if ($source instanceof ResultInterface) {
            return $this->dumpResult($source);
        }

        $record = $this->dumpNamed($source, $this->catalog->steps);

        // without its secret the step is not the one the person has seen
        return $this->encode(Records::sensitive($source::class) === [] ? $record : ['name' => $record['name']]);
    }

    /**
     * @return StepInterface|null null when the new version of the application has no such step, or it had a secret
     */
    public function makeQuestion(string $json): StepInterface|null
    {
        try {
            $step = $this->makeStep($this->decode($json));
        } catch (DataException|UnknownNameException) {
            return null;
        }

        return $step instanceof StepInterface ? $step : null;
    }

    /**
     * Whether the answer to it is a secret. When the new version knows no such name, nobody can say that it is not.
     */
    public function isSecret(string $name): bool
    {
        $class = $this->catalog->steps[$name] ?? $this->catalog->results[$name] ?? null;

        return $class === null || (new ReflectionClass($class))->getAttributes(Sensitive::class) !== [];
    }

    /**
     * @return array{string, string} the name of the scenario and the start as JSON
     */
    public function dumpStart(object $start): array
    {
        return [$this->scenarioOf($start), $this->encode(Records::dump($start))];
    }

    public function makeStart(string $scenario, string $json): object
    {
        $class = $this->catalog->scenarios[$scenario] ?? throw new UnknownNameException('scenario', $scenario);

        return Records::make($this->catalog->blueprints[$class]->start, $this->decode($json));
    }

    /**
     * Of a step or a result.
     */
    public function nameOf(ResultInterface|StepInterface $object): string
    {
        return $this->nameIn($object, $object instanceof StepInterface ? $this->catalog->steps : $this->catalog->results);
    }

    /**
     * The name of the scenario that begins so.
     */
    public function scenarioOf(object $start): string
    {
        $class = $this->catalog->starts[$start::class] ?? throw new UnknownNameException('start', $start::class);

        return $this->catalog->blueprints[$class]->name;
    }

    private function makeStep(mixed $step): StepInterface|SubdialogInterface
    {
        $object = $this->makeNamed($step, 'step', $this->catalog->steps);

        return $object instanceof StepInterface || $object instanceof SubdialogInterface
            ? $object
            : throw new DataException('The stored step is broken.');
    }

    /**
     * @param array<string, class-string> $names
     *
     * @return array{name: string, data: object}
     */
    private function dumpNamed(object $object, array $names): array
    {
        return ['name' => $this->nameIn($object, $names), 'data' => (object) Records::dump($object)];
    }

    /**
     * @param array<string, class-string> $names
     */
    private function nameIn(object $object, array $names): string
    {
        $name = array_search($object::class, $names, true);

        return $name === false ? throw new UnknownNameException('name for', $object::class) : (string) $name;
    }

    /**
     * @param array<string, class-string> $names
     */
    private function makeNamed(mixed $record, string $kind, array $names): object
    {
        if (!is_array($record) || !is_string($record['name'] ?? null) || !is_array($record['data'] ?? null)) {
            throw new DataException('The stored ' . $kind . ' is broken.');
        }

        return Records::make(
            $names[$record['name']] ?? throw new UnknownNameException($kind, $record['name']),
            $record['data'],
        );
    }

    /**
     * @param array<mixed> $data
     */
    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $json): array
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : throw new DataException('The stored data is broken.');
    }
}
