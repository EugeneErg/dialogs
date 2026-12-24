<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

/**
 * A type that reads itself from what a person has written, an e-mail or a phone.
 */
interface ParsedInterface
{
    /**
     * @return static|null null when the text is something else
     */
    public static function parse(string $text): static|null;
}
