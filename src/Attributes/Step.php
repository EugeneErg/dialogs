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
    public function __construct(public string $name)
    {
    }
}
