<?php

declare(strict_types=1);

namespace Example\Tests;

use Example\Telegram\TelegramApiInterface;
use Example\Telegram\TelegramException;

use function count;
use function is_string;

final class FakeTelegram implements TelegramApiInterface
{
    /**
     * @var list<array{string, array<string, mixed>}>
     */
    public array $calls = [];

    public TelegramException|null $failure = null;

    public function call(string $method, array $parameters): mixed
    {
        if ($this->failure !== null) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        $this->calls[] = [$method, $parameters];

        return ['message_id' => 100 + count($this->texts())];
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
