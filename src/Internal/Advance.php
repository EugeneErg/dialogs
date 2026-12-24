<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * What an input has led to: a question and the state that waits for its answer, or a result.
 *
 * @internal
 */
final readonly class Advance
{
    public function __construct(
        public Message|null $message,
        public State|null $state,
        public ResultInterface|null $result = null,
    ) {
    }
}
