<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Scenario;

#[Scenario('help')]
final readonly class HelpScenario
{
    public function start(HelpStart $start): Helped
    {
        return new Helped('We cook pizza');
    }
}
