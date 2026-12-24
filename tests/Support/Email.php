<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use EugeneErg\Dialogs\Contracts\ParsedInterface;

use const FILTER_VALIDATE_EMAIL;

final readonly class Email implements ParsedInterface
{
    public function __construct(public string $value)
    {
    }

    public static function parse(string $text): static|null
    {
        return filter_var($text, FILTER_VALIDATE_EMAIL) === false ? null : new self($text);
    }
}
