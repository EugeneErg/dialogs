<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Answer: string implements LabelInterface
{
    case Keep = 'keep';
    case Detach = 'detach';

    public function label(): string
    {
        return $this === self::Keep ? 'It is not me, keep it' : 'It is me, detach now';
    }
}
