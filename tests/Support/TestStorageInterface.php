<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ForgetInterface;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\MessageRecord;
use PDO;

/**
 * What our tests ask of a storage besides its contracts.
 */
interface TestStorageInterface extends ForgetInterface, OutboxStorageInterface, StorageInterface
{
    public function createTables(): void;

    /**
     * The last thing said in the chat.
     */
    public function lastMessage(Chat $chat): MessageRecord|null;

    public function pdo(): PDO;
}
