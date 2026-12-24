<?php

declare(strict_types=1);

namespace Example\Telegram;

use RuntimeException;
use Throwable;

final class TelegramException extends RuntimeException
{
    /**
     * @param int $code of HTTP; 0 when there was no answer
     * @param int|null $retryAfter how many seconds Telegram asks to wait
     */
    public function __construct(
        string $message,
        int $code = 0,
        public readonly int|null $retryAfter = null,
        Throwable|null $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
