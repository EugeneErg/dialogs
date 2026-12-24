<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Menu;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Files;

#[Scenario('menu')]
final readonly class MenuScenario
{
    public function start(MenuStart $start): AskDish
    {
        return new AskDish();
    }

    public function dish(AskDish $step, Dish $dish): AskPhoto
    {
        return new AskPhoto($dish);
    }

    public function photo(AskPhoto $step, Files $files): Served
    {
        return new Served($step->dish, $files->files[0]->id, $files->caption);
    }
}
