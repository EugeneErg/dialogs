<?php

declare(strict_types=1);

namespace Example\Tests;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class MovingClock implements ClockInterface
{
    public DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-01-01 00:00:00');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
