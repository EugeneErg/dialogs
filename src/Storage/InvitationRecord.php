<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Storage;

use DateTimeImmutable;

/**
 * A dialog that waits for a person to come by a link.
 */
final readonly class InvitationRecord
{
    /**
     * @param string $hash of the code: the code itself is known only to the one who has it
     * @param string $scenario the name
     * @param string $start JSON
     */
    public function __construct(
        public string $hash,
        public string $scenario,
        public string $start,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
