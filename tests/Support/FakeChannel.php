<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Outbox\ChannelInterface;
use EugeneErg\Dialogs\Scenario\StepInterface;
use Throwable;

use function count;

final class FakeChannel implements ChannelInterface
{
    /**
     * @var list<array{string, StepInterface, string|null}> the address, the step, what it replies to
     */
    public array $sent = [];

    public Throwable|null $failure = null;

    public function send(Chat $chat, StepInterface $step, string|null $replyTo): string
    {
        if ($this->failure !== null) {
            $failure = $this->failure;
            $this->failure = null;

            throw $failure;
        }

        $this->sent[] = [$chat->address, $step, $replyTo];

        return 'out-' . count($this->sent);
    }

    public function last(): StepInterface|null
    {
        return $this->sent[count($this->sent) - 1][1] ?? null;
    }
}
