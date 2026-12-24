<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Booking;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Day: string implements LabelInterface
{
    case Today = 'today';
    case Tomorrow = 'tomorrow';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
