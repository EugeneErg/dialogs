<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

use EugeneErg\Dialogs\Message\Phrase;

/**
 * An answer to choose, usually an enum: its label is what the person sees on the button.
 */
interface LabelInterface
{
    public function label(): Phrase|string;
}
