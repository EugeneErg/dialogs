<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateInterval;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Internal\Advance;
use EugeneErg\Dialogs\Internal\Answers;
use EugeneErg\Dialogs\Internal\Buttons;
use EugeneErg\Dialogs\Internal\Machine;
use EugeneErg\Dialogs\Internal\Messages;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Carries dialogs on. It goes to no network: what is to be said is saved together with the dialog.
 */
final readonly class Engine
{
    private Machine $machine;

    private States $states;

    /**
     * @param DateInterval $idle after this time without an answer a dialog no longer takes texts of the chat: a "hello"
     *                           next month is not an answer to a forgotten question. Its buttons still work
     * @param int $attempts how many times an event may fail before it is put aside
     */
    public function __construct(
        Scenarios $scenarios,
        private StorageInterface $storage,
        private ClockInterface $clock,
        private ListenerInterface|null $listener = null,
        private DateInterval $idle = new DateInterval('P1D'),
        private int $attempts = 3,
    ) {
        $this->machine = new Machine($scenarios);
        $this->states = new States($scenarios->catalog);
    }

    /**
     * Begins a dialog on our side, beside those that go on in the chat.
     *
     * @param string|null $person who may answer; null lets anybody in the chat
     */
    public function start(Chat $chat, object $start, string|null $person = null): Outcome
    {
        return $this->storage->atomically($chat, function () use ($chat, $start, $person): Outcome {
            $now = $this->clock->now();
            $id = bin2hex(random_bytes(16));
            $advance = $this->machine->start($start, new Turn($id, $chat, $person, $now));

            return $this->save(
                new DialogRecord($id, $chat, $person, $this->states->scenarioOf($start), 0, null, null, $now, $now),
                $advance,
                null,
            );
        });
    }

    /**
     * A person has done something.
     *
     * @throws Throwable whatever a scenario throws: give it to the messenger as a failure, and the event will come
     *                   again. After so many attempts there is an Outcome with the status Failed instead
     */
    public function receive(Incoming $message): Outcome
    {
        try {
            return $this->storage->atomically($message->chat, fn (): Outcome => $this->handle($message));
        } catch (Throwable $exception) {
            $now = $this->clock->now();

            try {
                $failures = $this->storage->countFailure($message->chat, $message->eventId, $now);
            } catch (Throwable) {
                // the storage itself is down: the first exception tells more
                throw $exception;
            }

            if ($failures < $this->attempts) {
                throw $exception;
            }

            $this->storage->atomically(
                $message->chat,
                fn (): bool => $this->storage->remember($message->chat, $message->eventId, $now),
            );

            return new Outcome(OutcomeStatus::Failed, exception: $exception);
        }
    }

    /**
     * Something has happened in the application: paid, an operator has answered.
     *
     * @param string|null $eventId an event that may come twice, such as a webhook of a bank, is then handled once
     */
    public function signal(string $dialogId, object $event, string|null $eventId = null): Outcome
    {
        $chat = $this->storage->findDialog($dialogId)?->chat;

        if ($chat === null) {
            return new Outcome(OutcomeStatus::Ignored);
        }

        return $this->storage->atomically($chat, function () use ($chat, $dialogId, $event, $eventId): Outcome {
            $now = $this->clock->now();

            if ($eventId !== null && !$this->storage->remember($chat, 'signal:' . $dialogId . ':' . $eventId, $now)) {
                return new Outcome(OutcomeStatus::Duplicate, $dialogId);
            }

            // read again: it could change before we have got the lock
            $dialog = $this->storage->findDialog($dialogId);

            if ($dialog?->state === null) {
                return new Outcome(OutcomeStatus::Ignored, $dialogId);
            }

            $state = $this->states->make($dialog->state);
            $advance = $this->machine->send($state, $event, new Turn($dialog->id, $chat, $dialog->person, $now));

            return $advance === null
                ? new Outcome(OutcomeStatus::Ignored, $dialogId)
                : $this->save($dialog, $advance, $state);
        });
    }

    private function handle(Incoming $message): Outcome
    {
        if (!$this->storage->remember($message->chat, $message->eventId, $this->clock->now())) {
            return new Outcome(OutcomeStatus::Duplicate);
        }

        return $message->button === null ? $this->hear($message) : $this->press($message, $message->button);
    }

    private function press(Incoming $message, string $button): Outcome
    {
        [$id, $number] = Buttons::read($button) ?? ['', 0];
        $question = $id === '' ? null : $this->storage->findMessage($id);
        $dialog = $question === null ? null : $this->storage->findDialog($question->dialogId);

        if ($question === null
            || $dialog?->state === null
            || !$question->chat->isEqual($message->chat)
            || !$this->isOf($dialog, $message)
        ) {
            return new Outcome(OutcomeStatus::Ignored);
        }

        if ($question->number !== $dialog->number) {
            return new Outcome(OutcomeStatus::Stale, $dialog->id);
        }

        $option = Messages::make($question->content)->options[$number] ?? null;

        if ($option === null) {
            return new Outcome(OutcomeStatus::Ignored, $dialog->id);
        }

        $state = $this->states->make($dialog->state);
        $advance = $this->machine->press($state, $option, $this->turn($dialog, $message));

        return $this->save($dialog, $advance, $state, $message, $option);
    }

    private function hear(Incoming $message): Outcome
    {
        $question = $message->replyTo === null ? null : $this->storage->findSent($message->chat, $message->replyTo);
        $dialog = $question === null ? null : $this->storage->findDialog($question->dialogId);

        if ($question !== null && $dialog?->state !== null && $this->isOf($dialog, $message)) {
            return $question->number === $dialog->number
                ? $this->answer($dialog, $dialog->state, $message)
                : new Outcome(OutcomeStatus::Stale, $dialog->id);
        }

        $since = $message->sentAt->sub($this->idle);

        foreach ($this->storage->findActive($message->chat) as $dialog) {
            if ($dialog->state === null || !$this->isOf($dialog, $message) || $dialog->askedAt <= $since) {
                continue;
            }

            return $this->answer($dialog, $dialog->state, $message);
        }

        return new Outcome(OutcomeStatus::Ignored);
    }

    private function answer(DialogRecord $dialog, string $json, Incoming $message): Outcome
    {
        $state = $this->states->make($json);
        $advance = $this->machine->receive($state, $message->parts, $this->turn($dialog, $message));
        $option = Answers::findOption(trim($message->text() ?? ''), $state->step()->message()->options);

        return $this->save($dialog, $advance, $state, $message, $option);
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

    /**
     * In a group there are others.
     */
    private function isOf(DialogRecord $dialog, Incoming $message): bool
    {
        return $dialog->person === null || $dialog->person === $message->person;
    }

    private function turn(DialogRecord $dialog, Incoming $message): Turn
    {
        return new Turn($dialog->id, $dialog->chat, $message->person, $this->clock->now(), $message);
    }

    /**
     * @param State|null $before null at the start
     * @param Option|null $chosen by the person
     */
    private function save(
        DialogRecord $dialog,
        Advance $advance,
        State|null $before,
        Incoming|null $message = null,
        Option|null $chosen = null,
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
        ));

        if ($advance->message !== null) {
            $this->storage->addMessage(new MessageRecord(
                bin2hex(random_bytes(12)),
                $dialog->chat,
                $dialog->id,
                $number,
                $this->states->nameOf($advance->result ?? $advance->step()),
                Messages::dump($advance->message),
                $now,
                $advance->message->isReply ? $message?->messageId : null,
            ));
        }

        if ($advance->result === null) {
            return new Outcome(OutcomeStatus::Asked, $dialog->id, $advance->step());
        }

        $this->listener?->closed(
            new Closed($dialog->id, $dialog->chat, $dialog->person, $dialog->scenario, $advance->result),
        );

        return new Outcome(OutcomeStatus::Finished, $dialog->id, result: $advance->result);
    }
}
