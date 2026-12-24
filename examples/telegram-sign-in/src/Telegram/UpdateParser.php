<?php

declare(strict_types=1);

namespace Example\Telegram;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Text;

use function is_array;
use function is_int;
use function is_string;

/**
 * An update of the Bot API as an event of a dialog. Only private chats: in a group anybody could press the button.
 */
final readonly class UpdateParser
{
    /**
     * Presses and messages have ids of their own, and they could be the same.
     */
    public const string PRESS = 'press-';

    /**
     * @param array<mixed> $update
     */
    public function parse(array $update, DateTimeImmutable $now): Incoming|null
    {
        $press = $update['callback_query'] ?? null;
        $message = is_array($press) ? $press['message'] ?? null : $update['message'] ?? null;
        $from = is_array($press) ? $press['from'] ?? null : (is_array($message) ? $message['from'] ?? null : null);
        $chat = is_array($message) ? $message['chat'] ?? null : null;

        if (!is_array($message)
            || !is_array($from)
            || !is_array($chat)
            || ($chat['type'] ?? null) !== 'private'
            || !is_int($chat['id'] ?? null)
            || !is_int($from['id'] ?? null)
            || !is_int($message['message_id'] ?? null)
        ) {
            return null;
        }

        $to = new Chat('telegram', (string) $chat['id']);
        $person = (string) $from['id'];
        $language = is_string($from['language_code'] ?? null) ? $from['language_code'] : null;

        if (is_array($press)) {
            return is_string($press['id'] ?? null) && is_string($press['data'] ?? null)
                ? new Incoming($to, self::PRESS . $press['id'], $person, $now, button: $press['data'], language: $language)
                : null;
        }

        $id = (string) $message['message_id'];
        $reply = $message['reply_to_message'] ?? null;

        return new Incoming(
            $to,
            $id,
            $person,
            is_int($message['date'] ?? null) ? new DateTimeImmutable('@' . $message['date']) : $now,
            is_string($message['text'] ?? null) ? [new Text($message['text'])] : [],
            messageId: $id,
            replyTo: is_array($reply) && is_int($reply['message_id'] ?? null) ? (string) $reply['message_id'] : null,
            language: $language,
        );
    }
}
