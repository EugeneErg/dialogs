<?php

declare(strict_types=1);

namespace Example\SignIn;

/**
 * Somebody has come with a code.
 */
final readonly class Confirm
{
    public function __construct(public string $code)
    {
    }
}
