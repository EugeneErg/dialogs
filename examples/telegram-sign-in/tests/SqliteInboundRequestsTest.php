<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\Testing\InboundRequestPromises;
use Example\Database;
use Example\SqliteInboundRequests;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SqliteInboundRequestsTest extends TestCase
{
    use InboundRequestPromises;

    private SqliteInboundRequests $repository;

    protected function setUp(): void
    {
        $this->repository = new SqliteInboundRequests(new Database(':memory:'));
    }

    protected function requests(): InboundRequestRepositoryInterface
    {
        return $this->repository;
    }
}
