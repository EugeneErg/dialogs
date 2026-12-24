<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use EugeneErg\PreparerPdo\Connection;
use PDO;

/**
 * SQLite, or the database of DIALOGS_DSN.
 */
final readonly class Storages
{
    /**
     * With empty tables.
     *
     * @param string $file for SQLite
     */
    public static function create(string $file): TestStorageInterface
    {
        $storage = self::connect($file);
        $storage->createTables();

        return $storage;
    }

    public static function connect(string $file): TestStorageInterface
    {
        $dsn = getenv('DIALOGS_DSN');
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

        if ($dsn === false || $dsn === '') {
            return new SqliteStorage(new PDO('sqlite:' . $file, options: $options));
        }

        $pdo = new PDO($dsn, options: $options);

        return new DatabaseStorage(new Connection($pdo), $pdo);
    }
}
