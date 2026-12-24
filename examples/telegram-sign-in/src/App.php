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
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\Scenarios;
use Example\SignIn\Router;
use Example\SignIn\SignInScenario;
use Example\Telegram\TelegramApiInterface;
use Example\Telegram\TelegramChannel;
use Example\Telegram\UpdateParser;
use Psr\Clock\ClockInterface;
use Throwable;

final readonly class App
{
    private InboundCode $codes;

    private Identities $identities;

    private Engine $engine;

    private Outbox $outbox;

    private Action $signIn;

    public function __construct(
        Database $database,
        TelegramApiInterface $telegram,
        private ClockInterface $clock,
        string $site,
    ) {
        $this->signIn = new Action('sign-in');
        $this->codes = new InboundCode(new ProviderType('telegram'), new SqliteInboundRequests($database), $clock);
        $this->identities = new Identities(new SqliteIdentities($database), $clock);

        $dialogs = new SqliteDialogs($database);
        $scenarios = new Scenarios(
            [SignInScenario::class],
            // a container of a framework would be here
            fn (): object => new SignInScenario($this->codes, $site),
        );
        $this->engine = new Engine($scenarios, $dialogs, $clock, new Router());
        $this->outbox = new Outbox(
            $this->engine,
            $dialogs,
            ['telegram' => new TelegramChannel($telegram, $clock)],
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
        $this->outbox->answer($message);

        return $outcome;
    }

    /**
     * Hears those who are silent, and sends what a failure has left. Call it every minute.
     *
     * @return list<Throwable> for a log: what has failed will be tried again
     */
    public function everyMinute(): array
    {
        $silent = $this->engine->tick();

        return [...$silent->exceptions, ...$this->outbox->deliver()->exceptions];
    }
}
