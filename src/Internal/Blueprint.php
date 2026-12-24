<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

/**
 * A scenario as its methods describe it.
 *
 * @internal
 */
final readonly class Blueprint
{
    /**
     * @param class-string $class
     * @param class-string $start
     * @param array<class-string, array<string, string>> $methods by a step and an input
     * @param array<string, list<class-string>> $returns by a method
     */
    public function __construct(
        public string $class,
        public string $name,
        public string $start,
        public string $startMethod,
        public array $methods,
        public array $returns,
    ) {
    }

    /**
     * @return list<string>
     */
    public function inputs(string $step): array
    {
        return array_keys($this->methods[$step] ?? []);
    }

    /**
     * Everything the methods may give.
     *
     * @return list<class-string>
     */
    public function targets(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->returns))));
    }
}
