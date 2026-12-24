<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Album;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

use function count;

/**
 * Gathers as many as there are.
 */
#[Step('claim.photos')]
final readonly class AskPhotos implements StepInterface
{
    /**
     * @param list<string> $photos
     */
    public function __construct(
        public string $plate,
        public array $photos = [],
    ) {
    }

    public function message(): Message
    {
        return Message::text($this->photos === [] ? 'Photos?' : 'Photos: ' . count($this->photos) . '. More?');
    }
}
