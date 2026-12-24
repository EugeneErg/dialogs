<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Contracts;

/**
 * A step that asks by a whole other scenario. Its results come to the scenario as answers to this step.
 */
interface SubdialogInterface
{
    /**
     * @return object the start of the other scenario; an implementation must name its class as the return type
     */
    public function start(): object;
}
