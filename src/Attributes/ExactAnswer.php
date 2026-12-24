<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * The step asks for a consent: only what is on a button is an answer, pressed or written. An interpreter is never asked
 * what the person could mean: "well, maybe" is not "pay".
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class ExactAnswer
{
}
