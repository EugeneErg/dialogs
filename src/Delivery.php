<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Throwable;

/**
 * What Outbox::deliver() has done.
 */
final readonly class Delivery
{
    /**
     * @param int $sent how many messages have gone, a long one in parts is one
     * @param list<array{MessageRecord, Rejected}> $rejected those that will never come to the person
     * @param list<Throwable> $exceptions of messages that will be sent again: write them to a log
     */
    public function __construct(
        public int $sent,
        public array $rejected,
        public array $exceptions,
    ) {
    }
}
