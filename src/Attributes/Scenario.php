<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * The name of a scenario in a storage. A class may be renamed, the name may not.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Scenario
{
    public function __construct(public string $name)
    {
    }
}
