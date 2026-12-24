<?php

declare(strict_types=1);

require '/work/nutgram/vendor/autoload.php';

use SergiX44\Nutgram\Configuration;
use SergiX44\Nutgram\Conversations\Conversation;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\RunningMode\Webhook;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;

const DB = 'sqlite:/work/run/nutgram.db';

final class Order extends Conversation
{
    public int $count = 0;

    public string $city = '';

    protected string|null $step = 'start';

    public function start(Nutgram $bot): void
    {
        $bot->sendMessage('How many?');
        $this->next('count');
    }

    public function count(Nutgram $bot): void
    {
        $t = $bot->message()?->text;

        if (!ctype_digit((string) $t)) {
            $bot->sendMessage('How many?');

            return;
        }

        $this->count = (int) $t;
        $bot->sendMessage('City?');
        $this->next('city');
    }

    public function city(Nutgram $bot): void
    {
        $t = $bot->message()?->text;

        if ($bot->isCallbackQuery() || !$t) {
            $bot->sendMessage('City?');

            return;
        }

        $this->city = $t;
        $this->ask($bot);
        $this->next('confirm');
    }

    public function confirm(Nutgram $bot): void
    {
        if (!$bot->isCallbackQuery()) {
            $this->ask($bot);

            return;
        }

        $bot->answerCallbackQuery();

        if ($bot->callbackQuery()->data === 'yes') {
            $p = new PDO(DB);
            $p->exec('PRAGMA busy_timeout=10000');
            $p->prepare('INSERT INTO orders VALUES(?)')->execute(["{$this->count} {$this->city}"]);
            $bot->sendMessage("Ordered {$this->count} to {$this->city}");
        } else {
            $bot->sendMessage('Cancelled');
        }
        $this->end();
    }

    private function ask(Nutgram $bot): void
    {
        $bot->sendMessage("Order {$this->count} to {$this->city}?", reply_markup: (new InlineKeyboardMarkup())->addRow(new InlineKeyboardButton('Yes', callback_data: 'yes'), new InlineKeyboardButton('No', callback_data: 'no')));
    }
}

if (($argv[1] ?? '') === 'init') {
    (new PDO(DB))->exec('CREATE TABLE orders(text TEXT)');

    exit;
}

if (($argv[1] ?? '') === 'orders') {
    foreach ((new PDO(DB))->query('SELECT text FROM orders') as $r) {
        echo $r[0],"\n";
    }

    exit;
}

if (($argv[1] ?? '') === 'tick') {
    exit;
}

$cache = new Psr16Cache(new FilesystemAdapter('n', 0, '/work/run/cache'));
file_put_contents('/work/run/pid', getmypid());
$bot = new Nutgram('123456789:FAKE-token-for-tests_0123456789abcd', new Configuration(apiUrl: 'http://127.0.0.1:8300', cache: $cache, enableHttp2: false));
$bot->setRunningMode(Webhook::class);
$bot->onCommand('start', Order::class);
$bot->run();
