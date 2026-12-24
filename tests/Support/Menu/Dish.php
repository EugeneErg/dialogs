<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Menu;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Dish: string implements LabelInterface
{
    case Soup = 'soup';
    case Salad = 'salad';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
