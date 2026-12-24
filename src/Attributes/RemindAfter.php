<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * When a scenario gets Silence, counted from the question: 'PT1H', 'P1D' is after an hour and after a day.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RemindAfter
{
    /**
     * @var list<string>
     */
    public array $intervals;

    /**
     * @param string ...$intervals in ISO 8601, each longer than the one before
     */
    public function __construct(string ...$intervals)
    {
        $this->intervals = array_values($intervals);
    }
}
