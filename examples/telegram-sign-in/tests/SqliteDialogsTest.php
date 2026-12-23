<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Dialogs\Outbox\OutboxStorageInterface;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;
use EugeneErg\Dialogs\Testing\DialogStoragePromises;
use Example\Database;
use Example\SqliteDialogs;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SqliteDialogsTest extends TestCase
{
    use DialogStoragePromises;

    private SqliteDialogs $storage;

    protected function setUp(): void
    {
        $this->storage = new SqliteDialogs(new Database(':memory:'));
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
