<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Auths\Exceptions\VerificationFailedException;
use EugeneErg\Dialogs\OutcomeStatus;
use Example\App;
use Example\Database;
use Example\Origin;
use Example\Telegram\TelegramException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_slice;

use const PHP_BINARY;

/**
 * @internal
 */
final class SignInTest extends TestCase
{
    private const string UNKNOWN = 'The code is wrong or has expired. Get a new one on the site.';

    private FakeTelegram $telegram;

    private MovingClock $clock;

    private App $app;

    private int $updates = 0;

    protected function setUp(): void
    {
        $this->telegram = new FakeTelegram();
        $this->clock = new MovingClock();
        $this->app = new App(new Database(':memory:'), $this->telegram, $this->clock, 'shop.example');
    }

    #[Test]
    public function aUserSignsInAndComesBackTheSame(): void
    {
        $first = $this->app->startSignIn('Chrome, 203.0.113.5');
        $this->assertNull($this->app->finishSignIn($first->browserToken));

        $this->write('/start ' . $first->code);
        $this->assertStringContainsString('Sign in to shop.example?', $this->telegram->texts()[0]);
        $this->assertStringContainsString('From: Chrome, 203.0.113.5', $this->telegram->texts()[0]);
        $this->assertNull($this->app->finishSignIn($first->browserToken), 'The code alone lets nobody in.');

        $this->press('yes', 1);
        $this->assertSame('Done, go back to the site.', $this->telegram->texts()[1]);
        $user = $this->app->finishSignIn($first->browserToken);
        $this->assertNotNull($user);

        $second = $this->app->startSignIn('Safari, 203.0.113.6');
        $this->write(strtolower(implode('-', str_split($second->code, 4))));
        $this->press('yes', 3);
        $this->assertEquals($user, $this->app->finishSignIn($second->browserToken));

        $third = $this->app->startSignIn('Safari, 203.0.113.7');
        $this->write('/start ' . $third->code, 8);
        $this->press('yes', 5, 8);
        $this->assertNotEquals($user, $this->app->finishSignIn($third->browserToken));
    }

    #[Test]
    public function noLetsNobodyIn(): void
    {
        $started = $this->app->startSignIn('Chrome, 203.0.113.5');
        $this->write('/start ' . $started->code);
        $this->press('no', 1);

        $this->assertSame('Nobody was let in.', $this->telegram->texts()[1]);
        $this->press('yes', 1);
        $this->assertNull($this->app->finishSignIn($started->browserToken), 'A press after "No" changes nothing.');
    }

    #[Test]
    public function aTextIsNoConsent(): void
    {
        $started = $this->app->startSignIn('Chrome, 203.0.113.5');
        $this->write('/start ' . $started->code);
        $this->write('yes');

        $this->assertCount(2, $this->telegram->texts());
        $this->assertSame($this->telegram->texts()[0], $this->telegram->texts()[1]);
        $this->assertNull($this->app->finishSignIn($started->browserToken));
    }

    #[Test]
    public function aWrongCodeAsksNothing(): void
    {
        $this->write('/start WRONG');
        $this->write('hello');

        $this->assertSame([self::UNKNOWN, self::UNKNOWN], $this->telegram->texts());
    }

    #[Test]
    public function aCodeExpiresWhileTheBotWaits(): void
    {
        $started = $this->app->startSignIn('Chrome, 203.0.113.5');
        $this->write('/start ' . $started->code);
        $this->clock->now = $this->clock->now->modify('+10 minutes');
        $this->press('yes', 1);

        $this->assertSame(self::UNKNOWN, $this->telegram->texts()[1]);
        $this->expectException(VerificationFailedException::class);
        $this->app->finishSignIn($started->browserToken);
    }

    #[Test]
    public function aQuestionIsOverWithItsCode(): void
    {
        $started = $this->app->startSignIn('Chrome, 203.0.113.5');
        $this->write('/start ' . $started->code);
        $this->clock->now = $this->clock->now->modify('+10 minutes');
        $this->app->everyMinute();

        $this->assertSame(self::UNKNOWN, $this->telegram->texts()[1]);
        $this->assertSame(['editMessageText'], $this->methods(2), 'the buttons are gone');
        $this->press('yes', 1);
        $this->assertCount(2, $this->telegram->texts());
        $this->assertSame(['editMessageText', 'answerCallbackQuery'], $this->methods(2), 'the button stops spinning');
    }

    #[Test]
    public function theNameOfTheSiteIsBold(): void
    {
        $this->write('/start ' . $this->app->startSignIn('Chrome')->code);

        $this->assertSame([['type' => 'bold', 'offset' => 11, 'length' => 12]], $this->telegram->calls[0][1]['entities'] ?? null);
    }

    #[Test]
    public function telegramAsksToWait(): void
    {
        $this->telegram->failure = new TelegramException('Too Many Requests', 429, 30);
        $this->write('hello');
        $this->clock->now = $this->clock->now->modify('+29 seconds');
        $this->app->everyMinute();
        $this->assertSame([], $this->telegram->texts());

        $this->clock->now = $this->clock->now->modify('+1 second');
        $this->app->everyMinute();
        $this->assertSame([self::UNKNOWN], $this->telegram->texts());
    }

    #[Test]
    public function aGroupIsIgnored(): void
    {
        $started = $this->app->startSignIn('Chrome, 203.0.113.5');
        $update = $this->message('/start ' . $started->code, 7);
        $update['message']['chat']['type'] = 'group';

        $this->assertNull($this->app->handleUpdate($update));
        $this->assertSame([], $this->telegram->calls);
    }

    #[Test]
    public function anUpdateThatComesTwiceIsHandledOnce(): void
    {
        $update = $this->message('/start ' . $this->app->startSignIn('Chrome')->code, 7);

        $first = $this->app->handleUpdate($update);
        $second = $this->app->handleUpdate($update);

        $this->assertSame(OutcomeStatus::Asked, $first?->status);
        $this->assertSame(OutcomeStatus::Duplicate, $second?->status);
        $this->assertCount(1, $this->telegram->texts());
    }

    #[Test]
    public function theQuestionIsSentAfterAFailureOfTheNetwork(): void
    {
        $started = $this->app->startSignIn('Chrome');
        $this->telegram->failure = new TelegramException('No network.');

        $this->write('/start ' . $started->code);
        $this->assertSame([], $this->telegram->texts());

        $this->clock->now = $this->clock->now->modify('+1 minute');
        $this->assertSame([], $this->app->everyMinute());
        $this->assertCount(1, $this->telegram->texts());
        $this->press('yes', 1);
        $this->assertNotNull($this->app->finishSignIn($started->browserToken));
    }

    #[Test]
    public function aBlockedBotIsNotTriedAgain(): void
    {
        $this->telegram->failure = new TelegramException('Forbidden', 403);
        $this->write('hello');
        $this->clock->now = $this->clock->now->modify('+1 hour');

        $this->assertSame([], $this->app->everyMinute());
        $this->assertSame([], $this->telegram->calls);
    }

    #[Test]
    public function theOriginSaysNothingItsAuthorWants(): void
    {
        $this->assertSame(
            'an unknown browser, an unknown address',
            Origin::describe('You have won! Press Yes', 'Press Yes'),
        );
        $this->assertSame('Chrome, 203.0.113.5', Origin::describe('Mozilla/5.0 Chrome/143.0 Safari/537', '203.0.113.5'));
    }

    /**
     * Telegram repeats an update when the answer is slow, and both are handled at the same time.
     */
    #[Test]
    public function processesDoNotHandleOneUpdateTogether(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'dialogs');
        $this->assertIsString($file);

        try {
            new Database($file);
            $processes = [];

            for ($i = 0; $i < 8; ++$i) {
                $process = proc_open([PHP_BINARY, __DIR__ . '/worker.php', $file], [1 => ['pipe', 'w']], $pipes);
                $this->assertIsResource($process);
                $processes[] = [$process, $pipes[1]];
            }

            $statuses = [];
            $sent = 0;

            foreach ($processes as [$process, $pipe]) {
                [$handled, $count] = explode(' ', (string) stream_get_contents($pipe)) + ['', '0'];
                array_push($statuses, ...str_split($handled));
                $sent += (int) $count;
                $this->assertSame(0, proc_close($process));
            }

            // 20 updates in 8 processes
            $this->assertEquals(['D' => 140, 'F' => 20], array_count_values($statuses));
            $this->assertSame(20, $sent);
        } finally {
            array_map(unlink(...), glob($file . '*') ?: []);
        }
    }

    /**
     * @return list<string> of the calls after the first ones
     */
    private function methods(int $after): array
    {
        return array_column(array_slice($this->telegram->calls, $after), 0);
    }

    private function write(string $text, int $person = 7): void
    {
        $this->app->handleUpdate($this->message($text, $person));
    }

    private function press(string $button, int $message, int $person = 7): void
    {
        $this->app->handleUpdate(['callback_query' => [
            'id' => 'p' . ++$this->updates,
            'data' => $this->telegram->mark($message, $button === 'yes' ? 0 : 1),
            'from' => ['id' => $person],
            'message' => ['message_id' => $message, 'chat' => ['id' => $person, 'type' => 'private']],
        ]]);
    }

    /**
     * @return array{message: array{message_id: int, text: string, from: array{id: int}, chat: array{id: int, type: string}}}
     */
    private function message(string $text, int $person): array
    {
        return ['message' => [
            'message_id' => ++$this->updates,
            'text' => $text,
            'from' => ['id' => $person],
            'chat' => ['id' => $person, 'type' => 'private'],
        ]];
    }
}
