<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Transition\Repeat;

/**
 * The one of docs/specification.md.
 */
#[Scenario('pizza')]
final readonly class PizzaScenario
{
    /**
     * @param string $area where we deliver
     */
    public function __construct(private string $area = 'Main street')
    {
    }

    public function start(PizzaStart $start): AskSize
    {
        return new AskSize($start->pizza);
    }

    public function size(AskSize $step, Size $size): AskAddress
    {
        return new AskAddress($step->pizza, $size);
    }

    public function address(AskAddress $step, string $address): OutOfArea|WaitPayment
    {
        return str_starts_with($address, $this->area) ? new WaitPayment($step->pizza * 100) : new OutOfArea($address);
    }

    public function paid(WaitPayment $step, OrderPaid $event): Ordered
    {
        return new Ordered($event->order);
    }

    public function silence(AskAddress|AskSize $step, Silence $silence): Abandoned|Repeat
    {
        return $step instanceof AskSize && $silence->number === 1 ? new Repeat('Are you here?') : new Abandoned();
    }
}
