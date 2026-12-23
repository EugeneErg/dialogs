<?php

declare(strict_types=1);

namespace Example\Telegram;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\IncomingMessage;

use function is_array;
use function is_int;
use function is_string;

/**
 * An update of the Bot API as a message. Only private chats: in a group anybody could press the button.
 */
final readonly class UpdateParser
{
    /**
     * @param array<mixed> $update
     */
    public function parse(array $update, DateTimeImmutable $now): IncomingMessage|null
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
        $sender = (string) $from['id'];

        if (is_array($press)) {
            return is_string($press['id'] ?? null) && is_string($press['data'] ?? null)
                ? new IncomingMessage(
                    chat: $to,
                    id: 'press-' . $press['id'],
                    sentAt: $now,
                    replyTo: (string) $message['message_id'],
                    data: ['sender' => $sender, 'button' => $press['data'], 'press' => $press['id']],
                )
                : null;
        }

        $reply = $message['reply_to_message'] ?? null;

        return new IncomingMessage(
            chat: $to,
            id: (string) $message['message_id'],
            sentAt: $now,
            text: is_string($message['text'] ?? null) ? $message['text'] : null,
            replyTo: is_array($reply) && is_int($reply['message_id'] ?? null) ? (string) $reply['message_id'] : null,
            data: ['sender' => $sender],
        );
    }
}
