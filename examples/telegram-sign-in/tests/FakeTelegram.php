<?php

declare(strict_types=1);

namespace Example\Tests;

use Example\Telegram\TelegramApiInterface;
use Example\Telegram\TelegramException;
use LogicException;

use function count;
use function is_array;
use function is_string;

final class FakeTelegram implements TelegramApiInterface
{
    /**
     * @var list<array{string, array<string, mixed>}>
     */
    public array $calls = [];

    public TelegramException|null $failure = null;

    /**
     * @param int $before ids are after it: Telegram never gives one twice, whoever asks
     */
    public function __construct(private readonly int $before = 0)
    {
    }

    public function call(string $method, array $parameters): mixed
    {
        if ($this->failure !== null) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        $this->calls[] = [$method, $parameters];

        return ['message_id' => $this->before + count($this->texts())];
    }

    /**
     * What the button under a message brings back.
     *
     * @param int $message from 1
     */
    public function mark(int $message, int $button): string
    {
        $sent = array_values(array_filter($this->calls, static fn (array $call): bool => $call[0] === 'sendMessage'));
        $markup = $sent[$message - 1][1]['reply_markup'] ?? null;
        $rows = is_array($markup) ? $markup['inline_keyboard'] ?? null : null;
        $row = is_array($rows) ? $rows[$button] ?? null : null;
        $button = is_array($row) ? $row[0] ?? null : null;
        $mark = is_array($button) ? $button['callback_data'] ?? null : null;

        return is_string($mark) ? $mark : throw new LogicException('There is no such button.');
    }

    /**
     * @return list<string>
     */
    public function texts(): array
    {
        $texts = [];

        foreach ($this->calls as [$method, $parameters]) {
            if ($method === 'sendMessage' && is_string($parameters['text'] ?? null)) {
                $texts[] = $parameters['text'];
            }
        }

        return $texts;
    }
}
