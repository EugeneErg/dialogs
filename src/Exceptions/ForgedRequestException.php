<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Exceptions;

use RuntimeException;

/**
 * A webhook that is not from the messenger: answer 403, and do nothing.
 */
final class ForgedRequestException extends RuntimeException implements DialogsExceptionInterface
{
}
