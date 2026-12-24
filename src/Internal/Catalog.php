<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

/**
 * Scenarios that have been checked.
 *
 * @internal
 */
final readonly class Catalog
{
    /**
     * @param array<class-string, Blueprint> $blueprints by the class of a scenario
     * @param array<class-string, class-string> $starts scenarios by their starts
     * @param array<string, class-string> $scenarios by their names; the names they had before are here too, after the
     *                                               present ones, and so with the next two
     * @param array<string, class-string> $steps by their names
     * @param array<string, class-string> $results by their names
     */
    public function __construct(
        public array $blueprints,
        public array $starts,
        public array $scenarios,
        public array $steps,
        public array $results,
    ) {
    }
}
