<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Exceptions\DataException;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;

use function is_array;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Writes messages as JSON. The class of an enum is left out: it may be renamed while the message is in the messenger.
 *
 * @internal
 */
final readonly class Messages
{
    public static function dump(Message $message): string
    {
        $data = Records::dump($message);
        $data['options'] = array_map(
            static fn (Option $option): array => ['value' => $option->value, 'label' => $option->label],
            $message->options,
        );

        return json_encode($data, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    public static function make(string $json): Message
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return Records::make(Message::class, is_array($data) ? $data : throw new DataException('The stored message is broken.'));
    }
}
