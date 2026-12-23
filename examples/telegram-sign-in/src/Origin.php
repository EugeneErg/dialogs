<?php

declare(strict_types=1);

namespace Example;

use const FILTER_VALIDATE_IP;

/**
 * What the bot says about where a sign-in was started.
 *
 * The header is written by whoever has started it. Shown as it is, it could say "Your prize! Press Yes", so only known
 * names come through.
 */
final readonly class Origin
{
    public static function describe(string $userAgent, string $ip): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'an unknown browser',
        };

        return $browser . ', ' . (filter_var($ip, FILTER_VALIDATE_IP) === false ? 'an unknown address' : $ip);
    }
}
