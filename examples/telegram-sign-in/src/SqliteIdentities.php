<?php

declare(strict_types=1);

namespace Example;

use DateTimeImmutable;
use EugeneErg\Auths\Identity\Identity;
use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;

final readonly class SqliteIdentities implements IdentityRepositoryInterface
{
    public function __construct(private Database $database)
    {
    }

    public function findOwner(ProviderType $type, ChannelAddress $address): UserId|null
    {
        $row = $this->database->row(
            'SELECT user_id FROM identities WHERE type = :type AND address = :address',
            ['type' => $type->value, 'address' => $address->value],
        );

        return $row === null ? null : new UserId($row->string('user_id'));
    }

    public function findByUser(UserId $userId): array
    {
        return array_map(
            static fn (Row $row): Identity => new Identity(
                new ProviderType($row->string('type')),
                new ChannelAddress($row->string('address')),
                $row->time('created_at'),
            ),
            $this->database->rows(
                'SELECT * FROM identities WHERE user_id = :user ORDER BY created_at',
                ['user' => $userId->value],
            ),
        );
    }

    public function claim(
        ProviderType $type,
        ChannelAddress $address,
        UserId $userId,
        DateTimeImmutable $createdAt,
    ): bool {
        return $this->database->execute(
            'INSERT INTO identities VALUES (:type, :address, :user, :now) ON CONFLICT DO NOTHING',
            [
                'type' => $type->value,
                'address' => $address->value,
                'user' => $userId->value,
                'now' => $createdAt->getTimestamp(),
            ],
        ) === 1;
    }

    public function release(ProviderType $type, ChannelAddress $address, UserId $userId): bool
    {
        return $this->database->execute(
            'DELETE FROM identities WHERE type = :type AND address = :address AND user_id = :user',
            ['type' => $type->value, 'address' => $address->value, 'user' => $userId->value],
        ) === 1;
    }
}
