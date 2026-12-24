<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use UnexpectedValueException;

/**
 * The data of a step, a start or a result cannot be stored, or what is stored does not suit the class.
 */
final class DataException extends UnexpectedValueException implements DialogsExceptionInterface
{
}
