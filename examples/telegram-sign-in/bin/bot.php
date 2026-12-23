<?php

declare(strict_types=1);

use Example\App;
use Example\Telegram\HttpTelegramApi;

require __DIR__ . '/../src/bootstrap.php';

/** @var HttpTelegramApi $telegram */
/** @var App $app */
$offset = 0;
echo "The bot is listening.\n";

while (connection_status() === CONNECTION_NORMAL) {
    try {
        $updates = $telegram->call('getUpdates', ['offset' => $offset, 'timeout' => 30]);

        foreach (is_array($updates) ? $updates : [] as $update) {
            if (is_array($update) && is_int($update['update_id'] ?? null)) {
                $app->handleUpdate($update);
                $offset = $update['update_id'] + 1;
            }
        }

        $app->deliver();
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . "\n");
        sleep(3);
    }
}
