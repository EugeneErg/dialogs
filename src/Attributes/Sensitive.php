<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Attributes;

use Attribute;

/**
 * On a step: the answer to it is a secret, a password or a number of a card. It goes neither to the journal nor to the
 * interpreter.
 *
 * On a field of a step or a result: the value lives in the storage only while the dialog needs it. After the end nothing
 * is left of it, so such a field of a result must be nullable or have a default. One cannot go back to a step with it.
 *
 * What a message shows to the person is not hidden: it is the text of the application.
 */
#[Attribute(Attribute::TARGET_CLASS|Attribute::TARGET_PARAMETER|Attribute::TARGET_PROPERTY)]
final readonly class Sensitive
{
}
