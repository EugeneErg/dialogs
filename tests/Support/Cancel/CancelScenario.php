<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Cancel;

use EugeneErg\Dialogs\Attributes\Scenario;

#[Scenario('cancel')]
final readonly class CancelScenario
{
    public function start(CancelStart $start): Cancelled
    {
        return new Cancelled();
    }
}
