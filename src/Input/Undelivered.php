<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Input;

use EugeneErg\Dialogs\Channel\Reason;

/**
 * The question has not come to the person. Without a method for it the dialog is closed.
 */
final readonly class Undelivered
{
    /**
     * @param int $number from 1, how many questions in a row have not come. After the third the dialog is closed: nobody
     *                    is there
     */
    public function __construct(
        public Reason $reason,
        public int $number = 1,
    ) {
    }
}
