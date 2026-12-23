<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Dialog;
use EugeneErg\Dialogs\DialogStatus;
use EugeneErg\Dialogs\Exceptions\DialogClosedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class DialogTest extends TestCase
{
    #[Test]
    #[DataProvider('provideAClosedDialogDoesNotOpenAgainCases')]
    public function aClosedDialogDoesNotOpenAgain(DialogStatus $status): void
    {
        $now = new DateTimeImmutable('2026-01-01');
        $active = new Dialog('1', new Chat('telegram', '7'), 'pizza', [], $now, $now);
        $closed = match ($status) {
            DialogStatus::Cancelled => $active->cancel($now),
            DialogStatus::Switched => $active->switch($now),
            default => $active->finish([], $now),
        };

        $this->assertSame($status, $closed->status);
        $this->expectException(DialogClosedException::class);
        $closed->ask('question', $now);
    }

    /**
     * @return iterable<string, array{DialogStatus}>
     */
    public static function provideAClosedDialogDoesNotOpenAgainCases(): iterable
    {
        yield 'finished' => [DialogStatus::Finished];

        yield 'cancelled' => [DialogStatus::Cancelled];

        yield 'switched' => [DialogStatus::Switched];
    }
}
