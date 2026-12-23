<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Scenario;

/**
 * Ends the dialog.
 */
final readonly class Finish implements Transition
{
    /**
     * @param array<string, mixed> $result for the application; it is stored as JSON
     * @param StepInterface|null $farewell the last words; nothing waits for an answer to them
     */
    public function __construct(
        public array $result = [],
        public StepInterface|null $farewell = null,
        public bool $asReply = false,
    ) {
    }
}
