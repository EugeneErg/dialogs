<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Contracts\LabelInterface;
use EugeneErg\Dialogs\Message\Phrase;

/**
 * One of its values is the same as that of a Car.
 */
enum Extra: string implements LabelInterface
{
    case Seat = 's';

    public function label(): Phrase
    {
        return new Phrase('extra.seat');
    }
}
