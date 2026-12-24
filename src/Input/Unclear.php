<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

/**
 * An answer no method takes. Without a method for Unclear the question is repeated.
 */
final readonly class Unclear
{
    public function __construct(public string $text)
    {
    }
}
