<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Taxi;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Input\Unclear;
use EugeneErg\Dialogs\Message\Phrase;
use EugeneErg\Dialogs\Transition\Repeat;

/**
 * All that it says is in the language of the person.
 */
#[Scenario('taxi')]
final readonly class TaxiScenario
{
    public function start(TaxiStart $start): AskCar
    {
        return new AskCar($start->name);
    }

    public function car(AskCar $step, Car $car): AskExtra
    {
        return new AskExtra($step->name, $car);
    }

    public function silence(AskCar $step, Silence $silence): Repeat
    {
        return new Repeat(new Phrase('taxi.here'));
    }

    public function unclear(AskCar $step, Unclear $unclear): Repeat
    {
        return new Repeat(new Phrase('taxi.unclear', ['text' => $unclear->text]));
    }

    public function otherCar(AskExtra $step, Car $car): AskExtra
    {
        return new AskExtra($step->name, $car);
    }

    public function seat(AskExtra $step, Extra $extra): TaxiOrdered
    {
        return new TaxiOrdered($step->car, true);
    }

    public function passed(AskExtra $step, Stale $stale): AskExtra|Repeat
    {
        return $stale->answer instanceof Car ? new AskExtra($step->name, $stale->answer) : new Repeat();
    }
}
