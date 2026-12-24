<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Channel;

/**
 * It makes no sense to send it again.
 */
final readonly class Rejected
{
    public function __construct(
        public Reason $reason,
        public string $details = '',
    ) {
    }
}
