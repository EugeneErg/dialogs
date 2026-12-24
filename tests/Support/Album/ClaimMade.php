<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Album;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

#[Result('claim.made')]
final readonly class ClaimMade implements ResultInterface
{
    /**
     * @param list<string> $photos
     */
    public function __construct(
        public string $plate,
        public array $photos,
    ) {
    }

    public function message(): Message|null
    {
        return null;
    }
}
