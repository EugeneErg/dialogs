<?php

declare(strict_types=1);

namespace Bench;

require '/work/ours/vendor/autoload.php';

require '/dialogs/tests/Support/TestStorageInterface.php';

require '/dialogs/tests/Support/SqliteStorage.php';

use DateTimeImmutable;
use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\LabelInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Tests\Support\SqliteStorage;
use EugeneErg\DialogsTelegram\TelegramChannel;
use EugeneErg\DialogsTelegram\TelegramReceiver;
use EugeneErg\DialogsTelegram\UpdateReader;
use EugeneErg\TelegramBotApiClient\Domain\Update\Webhook\WebhookSecret;
use EugeneErg\TelegramBotApiClient\Telegram;
use Nyholm\Psr7\ServerRequest;
use PDO;
use Psr\Clock\ClockInterface;

enum Decision: string implements LabelInterface
{
    case Yes = 'Yes';
    case No = 'No';

    public function label(): string
    {
        return $this->value;
    }
}

final readonly class Start
{
}

#[Step('order.count')]
final readonly class AskCount implements StepInterface
{
    public function message(): Message
    {
        return Message::text('How many?');
    }
}

#[Step('order.city')]
final readonly class AskCity implements StepInterface
{
    public function __construct(public int $count)
    {
    }

    public function message(): Message
    {
        return Message::text('City?');
    }
}

#[Step('order.confirm')]
final readonly class AskConfirm implements StepInterface
{
    public function __construct(public int $count, public string $city)
    {
    }

    public function message(): Message
    {
        return Message::text("Order {$this->count} to {$this->city}?")->choices(...Decision::cases());
    }
}

#[Result('order.done')]
final readonly class Done implements ResultInterface
{
    public function __construct(public int $count, public string $city)
    {
    }

    public function message(): Message
    {
        return Message::text("Ordered {$this->count} to {$this->city}");
    }
}

#[Result('order.no')]
final readonly class Cancelled implements ResultInterface
{
    public function message(): Message
    {
        return Message::text('Cancelled');
    }
}

#[Scenario('order')]
final readonly class Order
{
    public function start(Start $s): AskCount
    {
        return new AskCount();
    }

    public function count(AskCount $s, int $count): AskCity
    {
        return new AskCity($count);
    }

    public function city(AskCity $s, string $city): AskConfirm
    {
        return new AskConfirm($s->count, $city);
    }

    public function confirm(AskConfirm $s, Decision $d): Done|Cancelled
    {
        return $d === Decision::Yes ? new Done($s->count, $s->city) : new Cancelled();
    }
}

final class Router implements RouterInterface
{
    public function command(Incoming $m): Open|null
    {
        return $m->text() === '/start' ? new Open(new Start()) : null;
    }

    public function reply(ResultInterface $a, Incoming $m): Open|null
    {
        return null;
    }

    public function other(Incoming $m): Open|null
    {
        return null;
    }
}

$clock = new class() implements ClockInterface {
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('+' . (int) getenv('LATER') . ' seconds');
    }
};
$db = '/work/run/ours.db';

if (($argv[1] ?? '') === 'init') {
    (new SqliteStorage(new PDO('sqlite:' . $db)))->createTables();

    exit;
}

$storage = new SqliteStorage(new PDO('sqlite:' . $db));
$telegram = Telegram::create('123456789:FAKE-token-for-tests_0123456789abcd', baseUrl: 'http://127.0.0.1:8300');
$engine = new Engine(new Scenarios([Order::class]), $storage, $clock, new Router());
$outbox = new Outbox($engine, $storage, ['telegram' => new TelegramChannel($telegram->bot(), $clock)], $clock);

if (($argv[1] ?? '') === 'tick') {
    $engine->tick();
    $outbox->deliver();

    exit;
}

if (($argv[1] ?? '') === 'orders') {
    foreach ($storage->pdo()->query("SELECT result FROM dialogs WHERE result LIKE '%count%'") as $r) {
        preg_match('/"count":(\\d+)/', $r[0], $a);
        preg_match('/"city":"([^"]*)"/', $r[0], $b);
        echo "{$a[1]} {$b[1]}\n";
    }

    exit;
}
file_put_contents('/work/run/pid', getmypid());
$secret = 'secret';
$receiver = new TelegramReceiver($telegram, new WebhookSecret($secret), new UpdateReader($clock, '@bench_bot'));
$request = new ServerRequest('POST', '/', ['X-Telegram-Bot-Api-Secret-Token' => $secret], file_get_contents('php://input'));

foreach ($receiver->read($request) as $message) {
    $o = $engine->receive($message);
    $d = $outbox->answer($message);

    foreach ([$o->exception, ...$d->exceptions] as $e) {
        if ($e) {
            error_log('ours: ' . $e->getMessage());
        }
    }
}
