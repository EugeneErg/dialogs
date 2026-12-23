<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Testing;

use EugeneErg\Dialogs\Outbox\OutboxStorageInterface;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;
use EugeneErg\Dialogs\Testing\DialogStoragePromises;
use EugeneErg\Dialogs\Tests\Support\InMemoryStorage;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class DialogStoragePromisesTest extends TestCase
{
    use DialogStoragePromises;

    private InMemoryStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new InMemoryStorage();
    }

    protected function storage(): DialogStorageInterface
    {
        return $this->storage;
    }

    protected function outbox(): OutboxStorageInterface
    {
        return $this->storage;
    }
}
