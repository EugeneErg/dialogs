<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Transition;

/**
 * Asks the question before the current one, with the data it had. What the scenario has done since is not undone. At
 * the first question it is the same as Repeat; at the first of a subdialog, the question before the subdialog.
 */
final readonly class Back
{
}
