<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * What a list in a step holds: PHP does not say it in a type.
 */
#[Attribute(Attribute::TARGET_PARAMETER|Attribute::TARGET_PROPERTY)]
final readonly class Items
{
    /**
     * @param class-string $class
     */
    public function __construct(public string $class)
    {
    }
}
