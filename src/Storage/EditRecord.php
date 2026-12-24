<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Storage;

/**
 * A sent message whose buttons are to be taken away.
 */
final readonly class EditRecord
{
    /**
     * @param string|null $chosen the answer to write in place of them
     */
    public function __construct(
        public MessageRecord $message,
        public string|null $chosen,
    ) {
    }
}
