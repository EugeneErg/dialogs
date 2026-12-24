<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

final readonly class OrderPaid
{
    public function __construct(public int $order)
    {
    }
}
