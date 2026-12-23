<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\Testing\IdentityPromises;
use Example\Database;
use Example\SqliteIdentities;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SqliteIdentitiesTest extends TestCase
{
    use IdentityPromises;

    private SqliteIdentities $repository;

    protected function setUp(): void
    {
        $this->repository = new SqliteIdentities(new Database(':memory:'));
    }

    protected function identities(): IdentityRepositoryInterface
    {
        return $this->repository;
    }
}
