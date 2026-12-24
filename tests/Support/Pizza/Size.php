<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Size: string implements LabelInterface
{
    case Small = '30';
    case Big = '40';

    public function label(): string
    {
        return $this->value . ' cm';
    }
}
