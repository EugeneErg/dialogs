<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit\Testing;

use EugeneErg\Dialogs\Contracts\ForgetInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Testing\StoragePromises;
use EugeneErg\Dialogs\Tests\Support\Storages;
use EugeneErg\Dialogs\Tests\Support\TestStorageInterface;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class StoragePromisesTest extends TestCase
{
    use StoragePromises;

    private string $file;

    private TestStorageInterface $storage;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        $this->storage = Storages::create($this->file);
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    protected function storage(): StorageInterface
    {
        return $this->storage;
    }

    protected function outbox(): OutboxStorageInterface
    {
        return $this->storage;
    }

    protected function outboxOfAnotherProcess(): OutboxStorageInterface
    {
        return Storages::connect($this->file);
    }

    protected function cleaner(): ForgetInterface
    {
        return $this->storage;
    }

    protected function storageOfAnotherProcess(): StorageInterface
    {
        return Storages::connect($this->file);
    }
}
