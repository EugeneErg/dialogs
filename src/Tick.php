<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use Throwable;

/**
 * What Engine::tick() has done.
 */
final readonly class Tick
{
    /**
     * @param list<Outcome> $outcomes of dialogs whose silence has been heard
     * @param list<Throwable> $exceptions of dialogs that will be tried again in a minute: write them to a log
     */
    public function __construct(
        public array $outcomes,
        public array $exceptions,
    ) {
    }
}
