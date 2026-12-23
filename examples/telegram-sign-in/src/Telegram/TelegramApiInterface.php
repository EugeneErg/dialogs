<?php

declare(strict_types=1);

namespace Example\Telegram;

interface TelegramApiInterface
{
    /**
     * @param array<string, mixed> $parameters
     *
     * @return mixed "result" of the answer
     *
     * @throws TelegramException
     */
    public function call(string $method, array $parameters): mixed;
}
