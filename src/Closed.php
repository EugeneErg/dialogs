<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use EugeneErg\Dialogs\Contracts\ResultInterface;

/**
 * A dialog that has ended.
 */
final readonly class Closed
{
    /**
     * @param string $scenario the name it began with
     */
    public function __construct(
        public string $dialogId,
        public Chat $chat,
        public string|null $person,
        public string $scenario,
        public ResultInterface $result,
    ) {
    }
}
