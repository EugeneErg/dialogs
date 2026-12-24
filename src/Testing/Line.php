<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

/**
 * A line of a talk.
 */
final readonly class Line
{
    public function __construct(
        public bool $isPerson,
        public string $text,
    ) {
    }
}
