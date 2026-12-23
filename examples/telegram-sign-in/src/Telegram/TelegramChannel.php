<?php

declare(strict_types=1);

namespace Example\Telegram;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Exceptions\UndeliverableException;
use EugeneErg\Dialogs\Outbox\ChannelInterface;
use EugeneErg\Dialogs\Scenario\StepInterface;
use Example\SignIn\Answer;
use Example\SignIn\AskConfirmation;
use Example\SignIn\Say;
use LogicException;

use function is_array;
use function is_int;

/**
 * All the texts and buttons.
 */
final readonly class TelegramChannel implements ChannelInterface
{
    public function __construct(
        private TelegramApiInterface $api,
        private string $site,
    ) {
    }

    public function send(Chat $chat, StepInterface $step, string|null $replyTo): string
    {
        $message = ['chat_id' => $chat->address, ...$this->render($step)];

        if ($replyTo !== null) {
            $message['reply_parameters'] = ['message_id' => (int) $replyTo, 'allow_sending_without_reply' => true];
        }

        try {
            $sent = $this->api->call('sendMessage', $message);
        } catch (TelegramException $exception) {
            // 403: the person has blocked the bot
            throw $exception->getCode() === 403
                ? new UndeliverableException($exception->getMessage(), previous: $exception)
                : $exception;
        }

        if (!is_array($sent) || !is_int($sent['message_id'] ?? null)) {
            throw new TelegramException('sendMessage: no message_id');
        }

        return (string) $sent['message_id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function render(StepInterface $step): array
    {
        return match (true) {
            $step instanceof AskConfirmation => [
                'text' => "Sign in to {$this->site}?\n\nFrom: {$step->origin}\n\n"
                    . 'If it was not you who opened the site just now, or somebody asked you to send this, press "No".',
                'reply_markup' => ['inline_keyboard' => [[
                    ['text' => 'Yes, it is me', 'callback_data' => 'yes'],
                    ['text' => 'No', 'callback_data' => 'no'],
                ]]],
            ],
            $step instanceof Say => ['text' => match ($step->answer) {
                Answer::Approved => 'Done, go back to the site.',
                Answer::Declined => 'Nobody was let in.',
                Answer::Unknown => 'The code is wrong or has expired. Get a new one on the site.',
            }],
            default => throw new LogicException('No text for ' . $step::class . '.'),
        };
    }
}
