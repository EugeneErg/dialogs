<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use DateTimeInterface;
use EugeneErg\Dialogs\Turn;

/**
 * The texts of the application in all its languages.
 */
interface TextsInterface
{
    /**
     * Called inside the transaction of the storage, for a question and again for the answer to it: keep the texts in
     * memory. An exception here stops the dialog: in production a missing text is better said as its key.
     *
     * @param array<string, bool|DateTimeInterface|float|int|string|null> $params put them into the text as they are: they
     *                                                                            may hold marks that are replaced later
     * @param Turn $turn who it is for: Turn::$user, if he has chosen a language, or Turn::$language
     */
    public function text(string $key, array $params, Turn $turn): string;
}
