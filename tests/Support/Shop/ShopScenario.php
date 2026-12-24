<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Shop;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Tests\Support\Pizza\Size;
use EugeneErg\Dialogs\Transition\Pass;
use EugeneErg\Dialogs\Transition\Repeat;

/**
 * Takes a size, and leaves all the rest to others.
 */
#[Scenario('shop')]
final readonly class ShopScenario
{
    public function start(ShopStart $start): AskSizes
    {
        return new AskSizes();
    }

    public function size(AskSizes $step, Size $size): Bought
    {
        return new Bought(5, $size);
    }

    public function other(AskSizes $step, Unclear $answer): Pass
    {
        return new Pass();
    }

    public function silence(AskSizes $step, Silence $silence): Repeat
    {
        return new Repeat('Are you here?');
    }
}
