<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

final readonly class DetachStart
{
    public function __construct(public int $detachment, public string $address)
    {
    }
}
