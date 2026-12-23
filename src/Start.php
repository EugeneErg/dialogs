<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

/**
 * Which scenario to start.
 */
final readonly class Start
{
    /**
     * @param array<string, mixed> $context for the scenario; it is stored as JSON
     * @param bool $parallel false cancels the other dialogs of the chat; true lets them wait: they go on when this one
     *                       ends, or at once by a reply to their question
     */
    public function __construct(
        public string $scenario,
        public array $context = [],
        public bool $parallel = false,
    ) {
    }
}
