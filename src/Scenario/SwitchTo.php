<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

/**
 * Ends the dialog and starts another scenario in its place.
 */
final readonly class SwitchTo implements Transition
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public string $scenario,
        public array $context = [],
    ) {
    }
}
