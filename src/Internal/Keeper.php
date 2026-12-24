<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Internal;

use EugeneErg\Dialogs\Closed;
use EugeneErg\Dialogs\CloseReason;
use EugeneErg\Dialogs\Contracts\JournalInterface;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Journal\Said;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use EugeneErg\Dialogs\Turn;
use Psr\Clock\ClockInterface;

/**
 * Writes down where dialogs have come: the state, what is to be said, whom to remind, who is to know. Always inside
 * StorageInterface::atomically().
 *
 * @internal
 */
final readonly class Keeper
{
    public function __construct(
        private StorageInterface $storage,
        private ClockInterface $clock,
        private Machine $machine,
        private States $states,
        private ListenerInterface|null $listener,
        private JournalInterface|null $journal,
    ) {
    }

    /**
     * @param State|null $before null at the start
     * @param Option|null $chosen by the person
     * @param int $reminders how many there have been since the question
     * @param int $undelivered how many questions in a row have not come
     */
    public function save(
        DialogRecord $dialog,
        Advance $advance,
        State|null $before,
        Incoming|null $message = null,
        Option|null $chosen = null,
        int $reminders = 0,
        int $undelivered = 0,
    ): Outcome {
        $now = $this->clock->now();
        $isMoved = $before === null || $advance->isMoveFrom($before);
        $number = $isMoved ? $dialog->number + 1 : $dialog->number;

        if ($isMoved && $before !== null) {
            $this->takeButtonsAway($dialog, $chosen);
        }

        $this->storage->saveDialog(new DialogRecord(
            $dialog->id,
            $dialog->chat,
            $dialog->person,
            $dialog->scenario,
            $number,
            $advance->state === null ? null : $this->states->dump($advance->state),
            $advance->result === null ? null : $this->states->dumpResult($advance->result),
            $dialog->createdAt,
            $now,
            $advance->state === null ? null : Reminders::next($advance->step(), $reminders, $now),
            $reminders,
            $undelivered,
            $dialog->user,
            $dialog->waiting,
            $dialog->language,
        ));

        if ($advance->message !== null) {
            $source = $advance->result ?? $advance->step();
            $this->journal?->said(new Said(
                $dialog->chat,
                $dialog->id,
                $dialog->user,
                $this->states->nameOf($source),
                $advance->message,
                $now,
            ));
            $this->storage->addMessage(new MessageRecord(
                bin2hex(random_bytes(12)),
                $dialog->chat,
                $dialog->id,
                $number,
                $this->states->nameOf($source),
                $this->states->dumpSource($source),
                Messages::dump($advance->message),
                $now,
                $advance->message->isReply ? $message?->messageId : null,
            ));
        }

        if ($advance->reason === null) {
            return new Outcome(OutcomeStatus::Asked, $dialog->id, $advance->step());
        }

        $this->tell($dialog, $advance->reason, $advance->result);
        $this->resume($dialog);

        return new Outcome(
            $advance->result === null ? OutcomeStatus::Closed : OutcomeStatus::Finished,
            $dialog->id,
            result: $advance->result,
        );
    }

    /**
     * Whatever it stands on. The scenario does not hear of it, the listener does.
     */
    public function close(DialogRecord $dialog, CloseReason $reason): Outcome
    {
        $this->takeButtonsAway($dialog, null);
        $this->storage->saveDialog(new DialogRecord(
            $dialog->id,
            $dialog->chat,
            $dialog->person,
            $dialog->scenario,
            $dialog->number,
            null,
            null,
            $dialog->createdAt,
            $dialog->askedAt,
            user: $dialog->user,
            language: $dialog->language,
        ));
        $this->tell($dialog, $reason, null);

        return new Outcome(OutcomeStatus::Closed, $dialog->id);
    }

    /**
     * The dialog that has waited for this one asks its question again, unless it has gone on by itself: its buttons work
     * all the time.
     */
    public function resume(DialogRecord $dialog): void
    {
        $waiting = $dialog->waiting === null ? null : $this->storage->findDialog($dialog->waiting);

        if ($waiting?->state === null || $waiting->askedAt > $dialog->createdAt) {
            return;
        }

        $state = $this->states->make($waiting->state);
        $turn = new Turn(
            $waiting->id,
            $waiting->chat,
            $waiting->person,
            $this->clock->now(),
            user: $waiting->user,
            language: $waiting->language,
        );
        $this->save($waiting, $this->machine->repeat($state, $turn), $state);
    }

    private function tell(DialogRecord $dialog, CloseReason $reason, ResultInterface|null $result): void
    {
        $this->listener?->closed(new Closed(
            $dialog->id,
            $dialog->chat,
            $dialog->person,
            $dialog->scenario,
            $reason,
            $result,
            $dialog->user,
        ));
    }

    /**
     * The person may see more than one copy of the question.
     */
    private function takeButtonsAway(DialogRecord $dialog, Option|null $chosen): void
    {
        foreach ($this->storage->findQuestion($dialog->id, $dialog->number) as $record) {
            $question = Messages::make($record->content);

            if ($question->options !== [] && $question->afterAnswer !== AfterAnswer::Keep) {
                $isShown = $question->afterAnswer === AfterAnswer::ShowChosen;
                $this->storage->addEdit($record->id, $isShown ? $chosen?->label : null);
            }
        }
    }
}
