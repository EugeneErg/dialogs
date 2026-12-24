<?php

declare(strict_types=1);

namespace Example\Telegram;

use EugeneErg\Dialogs\Channel\Button;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Channel\Sent;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ChannelInterface;
use EugeneErg\Dialogs\Message\Span;
use EugeneErg\Dialogs\Message\Style;
use Psr\Clock\ClockInterface;

use function is_array;
use function is_int;
use function strlen;

/**
 * Knows Telegram, and nothing of what is said.
 */
final readonly class TelegramChannel implements ChannelInterface
{
    public function __construct(
        private TelegramApiInterface $api,
        private ClockInterface $clock,
    ) {
    }

    public function limits(): Limits
    {
        // this bot sends no files
        return new Limits(text: 4096, buttons: 100, label: 64, hasAttachments: false);
    }

    public function send(Chat $chat, Outgoing $message): Later|Rejected|Sent
    {
        $parameters = ['chat_id' => $chat->address, ...$this->render($message)];

        if ($message->replyTo !== null) {
            $parameters['reply_parameters'] = ['message_id' => (int) $message->replyTo, 'allow_sending_without_reply' => true];
        }

        $result = $this->call('sendMessage', $parameters);

        if ($result instanceof Later || $result instanceof Rejected) {
            return $result;
        }

        return is_array($result) && is_int($result['message_id'] ?? null)
            ? new Sent((string) $result['message_id'])
            : throw new TelegramException('sendMessage: no message_id');
    }

    public function edit(Chat $chat, string $id, Outgoing $message): Later|Rejected|Sent
    {
        $result = $this->call('editMessageText', [
            'chat_id' => $chat->address,
            'message_id' => (int) $id,
            ...$this->render($message),
        ]);

        return $result instanceof Later || $result instanceof Rejected ? $result : new Sent($id);
    }

    public function acknowledge(Chat $chat, string $eventId): void
    {
        $this->api->call('answerCallbackQuery', ['callback_query_id' => substr($eventId, strlen(UpdateParser::PRESS))]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function call(string $method, array $parameters): mixed
    {
        try {
            return $this->api->call($method, $parameters);
        } catch (TelegramException $exception) {
            return match (true) {
                $exception->retryAfter !== null => new Later(
                    $this->clock->now()->modify('+' . $exception->retryAfter . ' seconds'),
                ),
                $exception->getCode() === 403 => new Rejected(Reason::Blocked, $exception->getMessage()),
                $exception->getCode() === 400 => new Rejected(Reason::Invalid, $exception->getMessage()),
                // nobody knows whether it has come
                default => throw $exception,
            };
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function render(Outgoing $message): array
    {
        return [
            'text' => $message->plain(),
            'entities' => $this->entities($message->spans),
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => ['inline_keyboard' => array_map(static fn (Button $button): array => [
                $button->url === null
                    ? ['text' => $button->label, 'callback_data' => $button->mark]
                    : ['text' => $button->label, 'url' => $button->url],
            ], $message->buttons)],
        ];
    }

    /**
     * The look is sent beside the text and not inside it, so there is nothing to escape.
     *
     * @param list<Span> $spans
     *
     * @return list<array<string, int|string>>
     */
    private function entities(array $spans): array
    {
        $entities = [];
        $offset = 0;

        foreach ($spans as $span) {
            // Telegram counts in UTF-16
            $length = intdiv(strlen(mb_convert_encoding($span->text, 'UTF-16LE', 'UTF-8')), 2);

            if ($span->style !== Style::Plain) {
                $entities[] = ['type' => $span->style->value, 'offset' => $offset, 'length' => $length];
            }

            if ($span->url !== null) {
                $entities[] = ['type' => 'text_link', 'offset' => $offset, 'length' => $length, 'url' => $span->url];
            }

            $offset += $length;
        }

        return $entities;
    }
}
