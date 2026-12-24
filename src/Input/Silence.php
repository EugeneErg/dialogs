<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * The person has not answered for as long as RemindAfter of the step says.
 */
final readonly class Silence
{
    /**
     * @param int $number from 1, which of the intervals has passed
     */
    public function __construct(public int $number)
    {
    }
}
