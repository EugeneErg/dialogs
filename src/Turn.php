<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateTimeImmutable;

/**
 * Around an input: who, where and when. Any method of a scenario may ask for it by its last parameter.
 */
final readonly class Turn
{
    /**
     * @param string $dialogId for Engine::signal()
     * @param string|null $person null when the dialog belongs to a chat, and nobody has answered yet
     * @param Incoming|null $message null when it is not a person who moves the dialog
     * @param string|null $user of the application, when he is known
     * @param string|null $understood what an interpreter has made of the text, when the answer is a guess. An important
     *                                step may ask again: "40 cm, right?"
     * @param string|null $language of the person, as the messenger has told it: "ru", "pt-BR"
     */
    public function __construct(
        public string $dialogId,
        public Chat $chat,
        public string|null $person,
        public DateTimeImmutable $now,
        public Incoming|null $message = null,
        public string|null $user = null,
        public string|null $understood = null,
        public string|null $language = null,
    ) {
    }
}
