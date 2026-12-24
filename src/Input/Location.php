<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * A part of a message: a place on the map.
 */
final readonly class Location
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
    }
}
