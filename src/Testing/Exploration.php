<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use EugeneErg\Dialogs\Message\Message;

/**
 * What Explorer has found.
 */
final readonly class Exploration
{
    /**
     * @param list<string> $failures exceptions, with the way to them
     * @param list<string> $unreached steps and results no way leads to
     * @param list<string> $unanswered what the explorer has nothing to answer with: give it by answers()
     * @param list<string> $circles steps from which there is no way to any result
     * @param list<string> $unsendable messages that some channel cannot send at all
     * @param list<string> $changes messages that will look otherwise in some channel: a list instead of buttons and so on.
     *                              Not a mistake, but worth a look
     * @param array<string, list<Message>> $messages all that is said, by the names of steps and results: to be read
     *                                               without going through the talk
     * @param bool $isWhole false when there were more states than allowed: then circles are not looked for
     */
    public function __construct(
        public array $failures,
        public array $unreached,
        public array $unanswered,
        public array $circles,
        public array $unsendable,
        public array $changes,
        public array $messages,
        public bool $isWhole,
    ) {
    }

    /**
     * All that should not be there. A test wants it to be empty.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return [
            ...$this->failures,
            ...$this->unreached,
            ...$this->unanswered,
            ...$this->circles,
            ...$this->unsendable,
        ];
    }
}
