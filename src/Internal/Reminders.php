<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\RemindAfter;
use EugeneErg\Dialogs\Contracts\StepInterface;
use ReflectionClass;

/**
 * @internal
 */
final readonly class Reminders
{
    /**
     * Each reminder is counted from the one before it. If we were down, and the first is late, the person still has all
     * the time that was promised till the second.
     *
     * @param int $count how many there have been
     * @param DateTimeImmutable $since the last of them, or the question
     */
    public static function next(StepInterface $step, int $count, DateTimeImmutable $since): DateTimeImmutable|null
    {
        $attribute = (new ReflectionClass($step))->getAttributes(RemindAfter::class)[0] ?? null;
        $intervals = $attribute?->newInstance()->intervals ?? [];

        if (!isset($intervals[$count])) {
            return null;
        }

        $next = $since->add(new DateInterval($intervals[$count]));

        if ($count === 0) {
            return $next;
        }

        $passed = $since->add(new DateInterval($intervals[$count - 1]))->getTimestamp() - $since->getTimestamp();

        return $next->modify('-' . $passed . ' seconds');
    }
}
