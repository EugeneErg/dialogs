<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Message\Message;

/**
 * What a scenario ends with. A readonly class with the attribute Result.
 */
interface ResultInterface
{
    /**
     * The last words; null ends in silence. They cannot have answers to choose: nobody waits for one.
     */
    public function message(): Message|null;
}
