<?php

declare(strict_types=1);

require '/work/chatflow/vendor/autoload.php';

use ChatFlow\Core\Context;
use ChatFlow\Scene\BaseScene;
use ChatFlow\SideEffect\SideEffect;
use ChatFlow\Storage\Drivers\DatabaseStorage;
use ChatFlow\Telegram\Bot;
use ChatFlow\View\View;
use Psr\Log\AbstractLogger;
use Telegram\Bot\Api;

final class CountScene extends BaseScene
{
    public function handle(Context $ctx): void
    {
        $ctx->ask('How many?')->validate('regex:/^\\d+$/', 'How many?')->handle('save');
    }

    public function save(Context $ctx): void
    {
        $ctx->session()->set('count', (int) $ctx->getText());
        $ctx->enter(CityScene::class);
    }
}

final class CityScene extends BaseScene
{
    public function handle(Context $ctx): void
    {
        $ctx->ask('City?')->validate('required', 'City?')->handle('save');
    }

    public function save(Context $ctx): void
    {
        $ctx->session()->set('city', $ctx->getText());
        $ctx->enter(ConfirmScene::class);
    }
}

final class ConfirmScene extends BaseScene
{
    public function handle(Context $ctx): void
    {
        $ctx->reply(View::text('Order ' . $ctx->session()->get('count') . ' to ' . $ctx->session()->get('city') . '?')
            ->addActionRow($this->sceneAction('Yes', 'onYes'), $this->sceneAction('No', 'onNo')));
    }

    public function onYes(Context $ctx): void
    {
        $ctx->ack();
        $s = $ctx->session();
        $ctx->schedule('order', ['count' => $s->get('count'), 'city' => $s->get('city')], (string) $s->get('order'));
        $ctx->reply('Ordered ' . $s->get('count') . ' to ' . $s->get('city'));
        $ctx->leave();
    }

    public function onNo(Context $ctx): void
    {
        $ctx->ack();
        $ctx->reply('Cancelled');
        $ctx->leave();
    }
}

$pdo = new PDO('sqlite:/work/run/chatflow.db');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA busy_timeout=10000');

if (($argv[1] ?? '') === 'init') {
    $pdo->exec(DatabaseStorage::createTableSql('sqlite'));
    $pdo->exec('CREATE TABLE orders(id TEXT PRIMARY KEY, text TEXT)');

    exit;
}

if (($argv[1] ?? '') === 'orders') {
    foreach ($pdo->query('SELECT text FROM orders') as $r) {
        echo $r[0],"\n";
    }

    exit;
}

$token = '123456789:FAKE-token-for-tests_0123456789abcd';
$log = new class() extends AbstractLogger {
    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!in_array($level, ['debug', 'info'], true)) {
            error_log("chatflow: {$level} {$message}");
        }
    }
};
$bot = new Bot($token, '/work/run', logger: $log, api: new Api($token, baseBotUrl: 'http://127.0.0.1:8300/bot'), storage: new DatabaseStorage($pdo));

foreach ([CountScene::class, CityScene::class, ConfirmScene::class] as $s) {
    $bot->registerScene($s);
}

$bot->command('start', static function (Context $ctx): void { $ctx->enter(CountScene::class, ['order' => bin2hex(random_bytes(6))]); });
// the handler respects the id, as their documentation asks
$bot->getApplication()->registerSideEffect('order', static function (SideEffect $effect) use ($pdo): array|null {
    $pdo->prepare('INSERT OR IGNORE INTO orders VALUES(?,?)')->execute([$effect->id, $effect->payload['count'] . ' ' . $effect->payload['city']]);

    return null;
});

if (($argv[1] ?? '') === 'tick') {
    $bot->getApplication()->drain('42');
    $bot->getApplication()->runDue();

    exit;
}
file_put_contents('/work/run/pid',getmypid());
$bot->runWebhook();
