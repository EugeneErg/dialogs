<?php

declare(strict_types=1);

namespace Example;

use EugeneErg\Auths\Exceptions\VerificationFailedException;
use EugeneErg\Auths\Identity\AttachResult;
use EugeneErg\Auths\Identity\Identities;
use EugeneErg\Auths\Inbound\InboundCode;
use EugeneErg\Auths\Inbound\StartedInboundCode;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Outbox\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\Scenario\Scenarios;
use Example\SignIn\Router;
use Example\SignIn\SignInScenario;
use Example\Telegram\TelegramApiInterface;
use Example\Telegram\TelegramChannel;
use Example\Telegram\TelegramException;
use Example\Telegram\UpdateParser;
use Psr\Clock\ClockInterface;

final readonly class App
{
    private InboundCode $codes;

    private Identities $identities;

    private Engine $engine;

    private Outbox $outbox;

    private Action $signIn;

    public function __construct(
        Database $database,
        private TelegramApiInterface $telegram,
        private ClockInterface $clock,
        string $site,
    ) {
        $this->signIn = new Action('sign-in');
        $this->codes = new InboundCode(new ProviderType('telegram'), new SqliteInboundRequests($database), $clock);
        $this->identities = new Identities(new SqliteIdentities($database), $clock);

        $dialogs = new SqliteDialogs($database);
        $scenarios = new Scenarios(['sign-in' => new SignInScenario($this->codes)]);
        $this->engine = new Engine($scenarios, $dialogs, new Router(), $clock);
        $this->outbox = new Outbox(
            $dialogs,
            $scenarios,
            ['telegram' => new TelegramChannel($telegram, $site)],
            $clock,
        );
    }

    /**
     * On the site.
     */
    public function startSignIn(string $origin): StartedInboundCode
    {
        return $this->codes->start($this->signIn, origin: $origin);
    }

    /**
     * On the site: the user, a new one when nobody has this Telegram; null while there is no answer in the bot.
     *
     * @throws VerificationFailedException
     */
    public function finishSignIn(string $browserToken): UserId|null
    {
        $proof = $this->codes->finish($browserToken, $this->signIn);

        if ($proof === null) {
            return null;
        }

        $owner = $this->identities->ownerOf($proof);

        if ($owner !== null) {
            return $owner;
        }

        // here a real application adds a row to its users
        $new = new UserId(bin2hex(random_bytes(8)));

        return $this->identities->attach($new, $proof) === AttachResult::Attached
            ? $new
            : $this->identities->ownerOf($proof);
    }

    /**
     * In the bot.
     *
     * @param array<mixed> $update
     */
    public function handleUpdate(array $update): Outcome|null
    {
        $message = (new UpdateParser())->parse($update, $this->clock->now());

        if ($message === null) {
            return null;
        }

        $outcome = $this->engine->receive($message);
        $this->outbox->deliver($message->chat);

        if (isset($message->data['press'])) {
            try {
                $this->telegram->call('answerCallbackQuery', ['callback_query_id' => $message->data['press']]);
            } catch (TelegramException) {
                // it only stops the spinner on the button, and fails for an old press
            }
        }

        return $outcome;
    }

    /**
     * Sends what a failure has left. Call it every minute.
     */
    public function deliver(): int
    {
        return $this->outbox->deliver();
    }
}
