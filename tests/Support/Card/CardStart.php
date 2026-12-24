<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Card;

final readonly class CardStart
{
    public function __construct(public int $order)
    {
    }
}
