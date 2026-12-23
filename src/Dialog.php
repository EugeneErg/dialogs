<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateTimeImmutable;
use EugeneErg\Dialogs\Exceptions\DialogClosedException;

/**
 * One run of a scenario in a chat, and its state machine: active on a step → active on the next one → … → finished,
 * cancelled or switched. What is closed never opens again.
 */
final readonly class Dialog
{
    /**
     * @param array<string, mixed> $context given at the start; the engine does not look into it
     * @param string|null $question the id of the outgoing message that asks the current step; null before the first
     * @param array<string, mixed>|null $result
     */
    public function __construct(
        public string $id,
        public Chat $chat,
        public string $scenario,
        public array $context,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public DialogStatus $status = DialogStatus::Active,
        public string|null $question = null,
        public array|null $result = null,
    ) {
    }

    public function ask(string $question, DateTimeImmutable $now): self
    {
        return $this->change(DialogStatus::Active, $now, $question);
    }

    /**
     * @param array<string, mixed> $result
     */
    public function finish(array $result, DateTimeImmutable $now): self
    {
        return $this->change(DialogStatus::Finished, $now, $this->question, $result);
    }

    public function cancel(DateTimeImmutable $now): self
    {
        return $this->change(DialogStatus::Cancelled, $now, $this->question);
    }

    public function switch(DateTimeImmutable $now): self
    {
        return $this->change(DialogStatus::Switched, $now, $this->question);
    }

    /**
     * @param array<string, mixed>|null $result
     */
    private function change(
        DialogStatus $status,
        DateTimeImmutable $now,
        string|null $question,
        array|null $result = null,
    ): self {
        if ($this->status !== DialogStatus::Active) {
            throw new DialogClosedException($this->id, $this->status);
        }

        return new self(
            $this->id,
            $this->chat,
            $this->scenario,
            $this->context,
            $this->createdAt,
            $now,
            $status,
            $question,
            $result,
        );
    }
}
