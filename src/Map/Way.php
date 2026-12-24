<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Map;

/**
 * One line of the map.
 */
final readonly class Way
{
    /**
     * @param class-string $from a start or a step
     * @param string|null $input a class or a scalar type; null at the start
     * @param class-string $to a step, a result, Repeat, Back, or the start of another scenario
     */
    public function __construct(
        public string $from,
        public string|null $input,
        public string $to,
    ) {
    }
}
