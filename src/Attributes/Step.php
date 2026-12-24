<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * The name of a step in a storage: it must live as long as the dialogs that stand on the step.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Step
{
    /**
     * @param list<string> $was the names it had before, or those of the steps that are no more: a dialog that stands on
     *                          one of them goes on from here. UpgradeInterface makes its data suit
     */
    public function __construct(public string $name, public array $was = [])
    {
    }
}
