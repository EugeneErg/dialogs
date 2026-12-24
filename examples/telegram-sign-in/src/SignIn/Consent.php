<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Consent: string implements LabelInterface
{
    case Yes = 'yes';
    case No = 'no';

    public function label(): string
    {
        return $this === self::Yes ? 'Yes, it is me' : 'No';
    }
}
