<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Message;

/**
 * Only what almost every messenger has.
 */
enum Style: string
{
    case Plain = 'plain';
    case Bold = 'bold';
    case Italic = 'italic';
    case Code = 'code';
}
