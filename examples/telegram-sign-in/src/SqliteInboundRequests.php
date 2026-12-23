<?php

declare(strict_types=1);

namespace Example;

use DateTimeImmutable;
use EugeneErg\Auths\Inbound\InboundRequest;
use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;

final readonly class SqliteInboundRequests implements InboundRequestRepositoryInterface
{
    public function __construct(private Database $database)
    {
    }

    public function add(InboundRequest $request): void
    {
        $this->database->execute(
            <<<'EOD'
                INSERT INTO inbound_requests
                             VALUES (:code, :token, :type, :action, :started_by, :origin, :created, :expires, NULL)
                EOD,
            [
                'code' => $request->codeHash,
                'token' => $request->browserTokenHash,
                'type' => $request->type->value,
                'action' => $request->action->value,
                'started_by' => $request->startedBy?->value,
                'origin' => $request->origin,
                'created' => $request->createdAt->getTimestamp(),
                'expires' => $request->expiresAt->getTimestamp(),
            ],
        );
    }

    public function findByCode(string $codeHash, DateTimeImmutable $now): InboundRequest|null
    {
        return $this->make($this->database->row(
            'SELECT * FROM inbound_requests WHERE code_hash = :hash AND expires_at > :now',
            ['hash' => $codeHash, 'now' => $now->getTimestamp()],
        ));
    }

    public function findByBrowserToken(string $browserTokenHash, DateTimeImmutable $now): InboundRequest|null
    {
        return $this->make($this->database->row(
            'SELECT * FROM inbound_requests WHERE browser_token_hash = :hash AND expires_at > :now',
            ['hash' => $browserTokenHash, 'now' => $now->getTimestamp()],
        ));
    }

    public function approve(string $codeHash, ChannelAddress $approvedBy, DateTimeImmutable $now): bool
    {
        return $this->database->execute(
            <<<'EOD'
                UPDATE inbound_requests SET approved_by = :sender
                             WHERE code_hash = :hash AND approved_by IS NULL AND expires_at > :now
                EOD,
            ['sender' => $approvedBy->value, 'hash' => $codeHash, 'now' => $now->getTimestamp()],
        ) === 1;
    }

    public function remove(string $browserTokenHash): bool
    {
        return $this->database->execute(
            'DELETE FROM inbound_requests WHERE browser_token_hash = :hash',
            ['hash' => $browserTokenHash],
        ) === 1;
    }

    private function make(Row|null $row): InboundRequest|null
    {
        if ($row === null) {
            return null;
        }

        $startedBy = $row->stringOrNull('started_by');
        $approvedBy = $row->stringOrNull('approved_by');

        return new InboundRequest(
            codeHash: $row->string('code_hash'),
            browserTokenHash: $row->string('browser_token_hash'),
            type: new ProviderType($row->string('type')),
            action: new Action($row->string('action')),
            startedBy: $startedBy === null ? null : new UserId($startedBy),
            origin: $row->stringOrNull('origin'),
            createdAt: $row->time('created_at'),
            expiresAt: $row->time('expires_at'),
            approvedBy: $approvedBy === null ? null : new ChannelAddress($approvedBy),
        );
    }
}
