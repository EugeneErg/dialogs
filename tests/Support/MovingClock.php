<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class MovingClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function move(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
