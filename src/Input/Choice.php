<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * The person has chosen an Option.
 */
final readonly class Choice
{
    public function __construct(public string $value)
    {
    }
}
