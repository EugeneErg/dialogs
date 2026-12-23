<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Exceptions\UndeliverableException;
use EugeneErg\Dialogs\Exceptions\UnknownChannelException;
use EugeneErg\Dialogs\Outbox\Outbox;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;
use EugeneErg\Dialogs\Scenario\Scenarios;
use EugeneErg\Dialogs\Tests\Support\FakeChannel;
use EugeneErg\Dialogs\Tests\Support\FrozenClock;
use EugeneErg\Dialogs\Tests\Support\InMemoryStorage;
use EugeneErg\Dialogs\Tests\Support\Pizza\PizzaScenario;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
final class OutboxTest extends TestCase
{
    private FrozenClock $clock;

    private InMemoryStorage $storage;

    private FakeChannel $channel;

    private Outbox $outbox;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->storage = new InMemoryStorage();
        $this->channel = new FakeChannel();
        $this->outbox = new Outbox(
            $this->storage,
            new Scenarios(['pizza' => new PizzaScenario()]),
            ['telegram' => $this->channel],
            $this->clock,
        );
    }

    #[Test]
    public function everyMessageIsSentOnce(): void
    {
        $this->add('a', '1');
        $this->add('b', '1');
        $this->add('c', '2');

        $this->assertSame(2, $this->outbox->deliver(new Chat('telegram', '1')));
        $this->assertSame(1, $this->outbox->deliver());
        $this->assertSame(0, $this->outbox->deliver());
        $this->assertSame(['1', '1', '2'], array_column($this->channel->sent, 0));
        $this->assertSame('b', $this->storage->findSent(new Chat('telegram', '1'), 'out-2')?->id);
    }

    #[Test]
    public function aMessageThatFailedIsSentLaterAndInOrder(): void
    {
        $this->add('a', '1');
        $this->add('b', '1');
        $this->channel->failure = new RuntimeException('No network.');

        try {
            $this->outbox->deliver();
            $this->fail('The failure must be seen.');
        } catch (RuntimeException) {
            $this->assertSame(0, $this->outbox->deliver(), 'The second message must not go before the first.');
        }

        $this->clock->move('+1 minute');
        $this->assertSame(2, $this->outbox->deliver());
        $this->assertSame('a', $this->storage->findSent(new Chat('telegram', '1'), 'out-1')?->id);
    }

    #[Test]
    public function aMessageThatCannotBeDeliveredDoesNotStopTheRest(): void
    {
        $this->add('a', '1');
        $this->add('b', '1');
        $this->channel->failure = new UndeliverableException('The bot is blocked.');

        $this->assertSame(1, $this->outbox->deliver());
        $this->clock->move('+1 hour');
        $this->assertSame(0, $this->outbox->deliver());
    }

    #[Test]
    public function anUnknownChannelIsAnError(): void
    {
        $this->add('a', '1', 'carrier pigeon');

        $this->expectException(UnknownChannelException::class);
        $this->outbox->deliver();
    }

    private function add(string $id, string $address, string $channel = 'telegram'): void
    {
        $this->storage->addOutgoing(new OutgoingMessage(
            $id,
            new Chat($channel, $address),
            'dialog',
            'pizza',
            'bye',
            [],
            null,
            new DateTimeImmutable('2026-01-01'),
        ));
    }
}
