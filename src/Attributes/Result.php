<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * The name of a result in a storage.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Result
{
    /**
     * @param list<string> $was the names it had before
     */
    public function __construct(public string $name, public array $was = [])
    {
    }
}
