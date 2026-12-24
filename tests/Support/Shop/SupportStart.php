<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

final readonly class SupportStart
{
    public function __construct(public int|null $order = null)
    {
    }
}
