<?php

declare(strict_types=1);

namespace Example\Telegram;

use SensitiveParameter;

use function is_array;
use function is_int;
use function is_string;

use const CURLINFO_RESPONSE_CODE;
use const CURLOPT_HTTPHEADER;
use const CURLOPT_POSTFIELDS;
use const CURLOPT_RETURNTRANSFER;
use const CURLOPT_TIMEOUT;
use const JSON_THROW_ON_ERROR;

final readonly class HttpTelegramApi implements TelegramApiInterface
{
    public function __construct(#[SensitiveParameter] private string $token)
    {
    }

    public function call(string $method, array $parameters): mixed
    {
        $curl = curl_init('https://api.telegram.org/bot' . $this->token . '/' . $method);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode((object) $parameters, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 35,
        ]);
        $body = curl_exec($curl);
        $answer = is_string($body) ? json_decode($body, true) : null;

        if (!is_array($answer) || ($answer['ok'] ?? false) !== true) {
            // the address has the token: it must not get into the message
            $description = is_array($answer) ? $answer['description'] ?? null : null;
            $parameters = is_array($answer) ? $answer['parameters'] ?? null : null;
            $retryAfter = is_array($parameters) ? $parameters['retry_after'] ?? null : null;

            throw new TelegramException(
                $method . ': ' . (is_string($description) ? $description : 'no answer'),
                curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
                is_int($retryAfter) ? $retryAfter : null,
            );
        }

        return $answer['result'] ?? null;
    }
}
