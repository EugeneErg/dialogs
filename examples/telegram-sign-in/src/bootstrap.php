<?php

declare(strict_types=1);

use Example\App;
use Example\Database;
use Example\SystemClock;
use Example\Telegram\HttpTelegramApi;

require __DIR__ . '/../vendor/autoload.php';

$token = getenv('TELEGRAM_TOKEN');

if ($token === false || $token === '') {
    throw new RuntimeException('Set TELEGRAM_TOKEN: @BotFather gives it.');
}

$telegram = new HttpTelegramApi($token);
$app = new App(
    new Database(__DIR__ . '/../app.sqlite'),
    $telegram,
    new SystemClock(),
    getenv('SITE') ?: 'localhost:8000',
);
