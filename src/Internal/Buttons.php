<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

/**
 * Marks of buttons: the message and the number of the option. Nothing in a mark can be changed for profit: the message
 * cannot be guessed, and the options are ours. At most 29 bytes; Telegram takes 64.
 *
 * @internal
 */
final readonly class Buttons
{
    public static function mark(string $messageId, int $option): string
    {
        return $messageId . ':' . $option;
    }

    /**
     * @return array{string, int}|null the id of the message and the number of the option from 0
     */
    public static function read(string $mark): array|null
    {
        return preg_match('~^([0-9a-f]{24}):(0|[1-9]\\d{0,3})$~D', $mark, $match) === 1 ? [$match[1], (int) $match[2]] : null;
    }
}
