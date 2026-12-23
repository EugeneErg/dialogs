<?php

declare(strict_types=1);

namespace Example\SignIn;

/**
 * What the last words are.
 */
enum Answer: string
{
    case Approved = 'approved';
    case Declined = 'declined';

    /**
     * The code is wrong, has expired or is used.
     */
    case Unknown = 'unknown';
}
