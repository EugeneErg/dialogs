<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Dialogs\Contracts\ForgetInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Testing\StoragePromises;
use Example\Database;
use Example\SqliteDialogs;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SqliteDialogsTest extends TestCase
{
    use StoragePromises;

    private string $file;

    private SqliteDialogs $storage;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = new SqliteDialogs(new Database($this->file));
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    protected function storage(): StorageInterface
    {
        return $this->storage;
    }

    protected function storageOfAnotherProcess(): StorageInterface
    {
        return new SqliteDialogs(new Database($this->file));
    }

    protected function outbox(): OutboxStorageInterface
    {
        return $this->storage;
    }

    protected function outboxOfAnotherProcess(): OutboxStorageInterface
    {
        return new SqliteDialogs(new Database($this->file));
    }

    protected function cleaner(): ForgetInterface
    {
        return $this->storage;
    }
}
