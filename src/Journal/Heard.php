<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Journal;

use EugeneErg\Dialogs\Incoming;

/**
 * What a person has said.
 */
final readonly class Heard
{
    /**
     * @param Incoming $message without parts when it is hidden
     * @param string|null $dialogId null when it was not an answer to anything: a command, an ordinary word
     * @param string|null $user of the application, when he is known
     * @param string|null $chosen what is written on the button that was pressed
     * @param bool $isHidden the answer to a step that is Sensitive, or a message that could not be handled: nobody knows
     *                       what is in it
     */
    public function __construct(
        public Incoming $message,
        public string|null $dialogId = null,
        public string|null $user = null,
        public string|null $chosen = null,
        public bool $isHidden = false,
    ) {
    }
}
