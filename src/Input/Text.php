<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * A part of a message: what the person has written.
 */
final readonly class Text
{
    public function __construct(public string $value)
    {
    }
}
