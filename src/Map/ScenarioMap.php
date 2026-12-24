<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Map;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Transition\Back;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;

use function in_array;

/**
 * Where a scenario may go, read from the types of its methods.
 */
final readonly class ScenarioMap
{
    /**
     * @param class-string $start
     * @param list<Way> $ways
     */
    public function __construct(
        public string $name,
        public string $start,
        public array $ways,
    ) {
    }

    /**
     * A stateDiagram of https://mermaid.js.org. Repeat, Back and Pass are left out: they lead
     * where the person has been.
     */
    public function toMermaid(): string
    {
        $names = $this->shortNames();
        $lines = [];
        $ends = [];

        foreach ($this->ways as $way) {
            if (in_array($way->to, [Repeat::class, Back::class, Pass::class], true)) {
                continue;
            }

            $lines[] = $way->input === null
                ? "[*] --> {$names[$way->to]}: {$names[$way->from]}"
                : "{$names[$way->from]} --> {$names[$way->to]}: " . $this->label($way->input);

            if (is_a($way->to, ResultInterface::class, true) || !isset($this->steps()[$way->to])) {
                $ends[] = "{$names[$way->to]} --> [*]";
            }
        }

        return "stateDiagram-v2\n    " . implode("\n    ", array_unique([...$lines, ...$ends])) . "\n";
    }

    /**
     * @return array<class-string, true>
     */
    private function steps(): array
    {
        $steps = [];

        foreach ($this->ways as $way) {
            if ($way->input !== null) {
                $steps[$way->from] = true;
            }
        }

        return $steps;
    }

    /**
     * Two classes of different namespaces may have the same short name.
     *
     * @return array<class-string, string>
     */
    private function shortNames(): array
    {
        $names = [];

        foreach ($this->ways as $way) {
            foreach ([$way->from, $way->to] as $class) {
                if (isset($names[$class])) {
                    continue;
                }

                $short = $this->short($class);
                $name = $short;

                for ($number = 2; in_array($name, $names, true); ++$number) {
                    $name = $short . $number;
                }

                $names[$class] = $name;
            }
        }

        return $names;
    }

    private function label(string $input): string
    {
        return match ($input) {
            'string' => 'text',
            'int', 'float' => 'number',
            default => $this->short($input),
        };
    }

    private function short(string $class): string
    {
        return substr((string) strrchr('\\' . $class, '\\'), 1);
    }
}
