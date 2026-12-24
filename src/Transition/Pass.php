<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Transition;

/**
 * "It is not for me": the message goes to Router::other(), as if there were no dialog. The dialog waits on its question
 * and asks it again when that other talk is over, or at once when nobody takes the message.
 */
final readonly class Pass
{
}
