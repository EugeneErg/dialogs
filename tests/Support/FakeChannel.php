<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use Closure;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Channel\Sent;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ChannelInterface;

use function count;

/**
 * Writes down what was sent. Ids of messages are "out-1", "out-2".
 */
final class FakeChannel implements ChannelInterface
{
    /**
     * @var list<array{string, Outgoing}> addresses and messages
     */
    public array $sent = [];

    /**
     * @var list<array{string, Outgoing}> ids and messages
     */
    public array $edited = [];

    /**
     * @var list<string>
     */
    public array $acknowledged = [];

    /**
     * What goes wrong; null when all is well.
     *
     * @var (Closure(Chat, Outgoing): (Later|Rejected|null))|null
     */
    public Closure|null $trouble = null;

    public function __construct(private readonly Limits $limits = new Limits())
    {
    }

    /**
     * SMS: neither buttons, nor looks, nor edits.
     */
    public static function poor(): self
    {
        return new self(new Limits(160, 0, 0, 1, false, false, false, false));
    }

    public function limits(): Limits
    {
        return $this->limits;
    }

    public function send(Chat $chat, Outgoing $message): Later|Rejected|Sent
    {
        $trouble = $this->trouble === null ? null : ($this->trouble)($chat, $message);

        if ($trouble !== null) {
            return $trouble;
        }

        $this->sent[] = [$chat->address, $message];

        return new Sent('out-' . count($this->sent));
    }

    public function edit(Chat $chat, string $id, Outgoing $message): Later|Rejected|Sent
    {
        $trouble = $this->trouble === null ? null : ($this->trouble)($chat, $message);

        if ($trouble !== null) {
            return $trouble;
        }

        $this->edited[] = [$id, $message];

        return new Sent($id);
    }

    public function acknowledge(Chat $chat, string $eventId): void
    {
        if ($this->trouble !== null) {
            ($this->trouble)($chat, new Outgoing('', []));
        }

        $this->acknowledged[] = $eventId;
    }

    /**
     * @return list<string>
     */
    public function texts(): array
    {
        return array_map(static fn (array $sent): string => $sent[1]->plain(), $this->sent);
    }
}
