<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use RuntimeException;

/**
 * Thrown by a channel when a message will never be delivered.
 */
final class UndeliverableException extends RuntimeException implements DialogsExceptionInterface
{
}
