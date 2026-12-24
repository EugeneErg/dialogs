<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

use PDO;

/**
 * The part of the application: which address is asked to be detached, and what was decided. It lives in the database of
 * the dialogs and is written in their transaction.
 */
final readonly class Detachments
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createTable(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS detachments');
        $this->pdo->exec('CREATE TABLE detachments (id INTEGER PRIMARY KEY, decision TEXT, decisions INTEGER NOT NULL)');
    }

    public function ask(int $id): void
    {
        $this->pdo->prepare('INSERT INTO detachments VALUES (?, NULL, 0)')->execute([$id]);
    }

    /**
     * Chats are not locked together: two answers from two channels meet here, and the first one wins.
     *
     * @return bool what has been decided, now or before: true is detached
     */
    public function decide(int $id, bool $isDetached): bool
    {
        $this->pdo
            ->prepare('UPDATE detachments SET decision = ?, decisions = decisions + 1 WHERE id = ? AND decision IS NULL')
            ->execute([$isDetached ? 'detached' : 'kept', $id]);

        return $this->find($id)['decision'] === 'detached';
    }

    /**
     * @return array{decision: string|null, decisions: int}
     */
    public function find(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT decision, decisions FROM detachments WHERE id = ?');
        $statement->execute([$id]);

        /** @var array{decision: string|null, decisions: int} $row */
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return ['decision' => $row['decision'], 'decisions' => (int) $row['decisions']];
    }
}
