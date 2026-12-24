<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

/**
 * An answer to choose, usually an enum: its label is what the person sees on the button.
 */
interface LabelInterface
{
    public function label(): string;
}
