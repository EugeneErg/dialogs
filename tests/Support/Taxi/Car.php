<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Contracts\LabelInterface;
use EugeneErg\Dialogs\Message\Phrase;

enum Car: string implements LabelInterface
{
    case Small = 's';
    case Big = 'b';

    public function label(): Phrase
    {
        return new Phrase('car.' . $this->value);
    }
}
