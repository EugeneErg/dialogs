<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Exceptions\DataException;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;

use function is_array;
use function is_string;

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
        return json_encode([
            'text' => $message->text,
            'options' => array_map(
                static fn (Option $option): array => ['value' => $option->value, 'label' => $option->label],
                $message->options,
            ),
        ], JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    public static function make(string $json): Message
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($data) || !is_string($data['text'] ?? null) || !is_array($data['options'] ?? null)) {
            throw new DataException('The stored message is broken.');
        }

        $options = [];

        foreach ($data['options'] as $option) {
            if (!is_array($option) || !is_string($option['value'] ?? null) || !is_string($option['label'] ?? null)) {
                throw new DataException('The stored message is broken.');
            }

            $options[] = new Option($option['value'], $option['label']);
        }

        return Message::text($data['text'])->choices(...$options);
    }
}
