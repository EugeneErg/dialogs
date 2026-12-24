<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pay;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Consent: string implements LabelInterface
{
    case Pay = 'pay';
    case Cancel = 'cancel';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
