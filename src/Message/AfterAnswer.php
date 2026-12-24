<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

/**
 * What becomes of the buttons of a question when the dialog goes on.
 */
enum AfterAnswer: string
{
    case RemoveButtons = 'remove';

    /**
     * And writes the answer in place of them.
     */
    case ShowChosen = 'show';

    case Keep = 'keep';
}
