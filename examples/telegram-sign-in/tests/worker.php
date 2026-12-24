<?php

declare(strict_types=1);

use EugeneErg\Dialogs\OutcomeStatus;
use Example\App;
use Example\Database;
use Example\SystemClock;
use Example\Tests\FakeTelegram;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? null;
$file = is_array($arguments) ? $arguments[1] ?? null : null;
$telegram = new FakeTelegram((int) getmypid() * 1000);
$app = new App(new Database(is_string($file) ? $file : ''), $telegram, new SystemClock(), 'shop.example');

for ($id = 1; $id <= 20; ++$id) {
    $outcome = $app->handleUpdate(['message' => [
        'message_id' => $id,
        'text' => '/start WRONG',
        'from' => ['id' => 7],
        'chat' => ['id' => 7, 'type' => 'private'],
    ]]);
    echo $outcome?->status === OutcomeStatus::Duplicate ? 'D' : 'F';
}

$app->everyMinute();
echo ' ', count($telegram->texts());
