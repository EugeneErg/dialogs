<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Contracts\InterpreterInterface;
use EugeneErg\Dialogs\Contracts\JournalInterface;
use EugeneErg\Dialogs\Contracts\ListenerInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Contracts\TextsInterface;
use EugeneErg\Dialogs\Contracts\UsersInterface;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Input\Stale;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Input\Undelivered;
use EugeneErg\Dialogs\Internal\Advance;
use EugeneErg\Dialogs\Internal\Answers;
use EugeneErg\Dialogs\Internal\Buttons;
use EugeneErg\Dialogs\Internal\Guess;
use EugeneErg\Dialogs\Internal\Keeper;
use EugeneErg\Dialogs\Internal\Machine;
use EugeneErg\Dialogs\Internal\Messages;
use EugeneErg\Dialogs\Internal\Reminders;
use EugeneErg\Dialogs\Internal\State;
use EugeneErg\Dialogs\Internal\States;
use EugeneErg\Dialogs\Internal\UnclearException;
use EugeneErg\Dialogs\Journal\Heard;
use EugeneErg\Dialogs\Message\Option;
use EugeneErg\Dialogs\Routing\Mode;
use EugeneErg\Dialogs\Routing\Open;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Carries dialogs on. It goes to no network: what is to be said is saved together with the dialog.
 */
final readonly class Engine
{
    /**
     * Dialogs taken at once.
     */
    private const int TICK = 100;

    /**
     * Questions in a row that may not come: a scenario that asks again and again of one who is not there must stop.
     */
    private const int UNDELIVERED = 3;

    private Machine $machine;

    private States $states;

    private Keeper $keeper;

    /**
     * @param RouterInterface|null $router without it only the application begins dialogs
     * @param UsersInterface|null $users without it a dialog knows only the user given to start()
     * @param InterpreterInterface|null $interpreter without it only exact answers are taken
     * @param JournalInterface|null $journal without it nobody keeps the talk
     * @param TextsInterface|null $texts without it messages may hold no Phrase
     * @param DateInterval $idle after this time without an answer a dialog no longer takes texts of the chat: a "hello"
     *                           next month is not an answer to a forgotten question. Its buttons still work
     * @param int $attempts how many times an event may fail before it is put aside
     */
    public function __construct(
        Scenarios $scenarios,
        private StorageInterface $storage,
        private ClockInterface $clock,
        private RouterInterface|null $router = null,
        private UsersInterface|null $users = null,
        ListenerInterface|null $listener = null,
        private InterpreterInterface|null $interpreter = null,
        private JournalInterface|null $journal = null,
        TextsInterface|null $texts = null,
        private DateInterval $idle = new DateInterval('P1D'),
        private int $attempts = 3,
    ) {
        $this->machine = new Machine($scenarios, $texts);
        $this->states = new States($scenarios->catalog);
        $this->keeper = new Keeper($storage, $clock, $this->machine, $this->states, $listener, $journal);
    }

    /**
     * Begins a dialog on our side, beside those that go on in the chat.
     *
     * @param string|null $person who may answer; null lets anybody in the chat
     * @param string|null $user of the application, when it knows whom it writes to
     * @param string|null $language for Turn::$language, until the messenger tells it
     */
    public function start(
        Chat $chat,
        object $start,
        string|null $person = null,
        string|null $user = null,
        string|null $language = null,
    ): Outcome {
        return $this->storage->atomically(
            $chat,
            fn (): Outcome => $this->begin($chat, $start, $person, $user, $language, null, null),
        );
    }

    /**
     * Prepares a dialog for one who will come by a link: a bot cannot write first in Telegram. The channel makes a link of
     * the code, and gives the code back in Incoming::$invitation.
     *
     * It is no sign-in: a link may be sent to another. Put nothing personal into the start.
     *
     * @param DateInterval $ttl how long the link works; it works once
     *
     * @return string 32 letters and digits
     */
    public function invite(object $start, DateInterval $ttl): string
    {
        $code = bin2hex(random_bytes(16));
        [$scenario, $data] = $this->states->dumpStart($start);
        $this->storage->addInvitation(
            new InvitationRecord(hash('sha256', $code), $scenario, $data, $this->clock->now()->add($ttl)),
        );

        return $code;
    }

    /**
     * Ends a dialog from our side: the order is gone, there is nothing to ask of. A dialog that waits for it goes on.
     */
    public function cancel(string $dialogId): Outcome
    {
        $chat = $this->storage->findDialog($dialogId)?->chat;

        return $chat === null
            ? new Outcome(OutcomeStatus::Ignored)
            : $this->storage->atomically($chat, function () use ($dialogId): Outcome {
                $dialog = $this->storage->findDialog($dialogId);

                if ($dialog?->state === null) {
                    return new Outcome(OutcomeStatus::Ignored, $dialogId);
                }

                $outcome = $this->keeper->close($dialog, CloseReason::Cancelled);
                $this->keeper->resume($dialog);

                return $outcome;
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
            return $this->understand($message);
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
                function () use ($message, $now): void {
                    $this->storage->remember($message->chat, $message->eventId, $now);
                    // it could be an answer to a step that is Sensitive
                    $this->journal?->heard(new Heard($message->withoutParts(), isHidden: true));
                },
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
            $advance = $this->machine->send($state, $event, $this->turnOf($dialog));

            return $advance === null
                ? new Outcome(OutcomeStatus::Ignored, $dialogId)
                : $this->keeper->save($dialog, $advance, $state);
        });
    }

    /**
     * Brings Silence to the scenarios of those who have not answered. Call it every minute, from any number of processes.
     */
    public function tick(): Tick
    {
        $outcomes = [];
        $exceptions = [];

        while (true) {
            $ids = $this->storage->findSilent($this->clock->now(), self::TICK);

            if ($ids === []) {
                return new Tick($outcomes, $exceptions);
            }

            foreach ($ids as $id) {
                try {
                    $outcome = $this->remind($id);
                } catch (Throwable $exception) {
                    // one broken dialog must not stop the clock for the rest
                    $this->storage->setReminder($id, $this->clock->now()->modify('+1 minute'));
                    $exceptions[] = $exception;

                    continue;
                }

                if ($outcome !== null) {
                    $outcomes[] = $outcome;
                }
            }
        }
    }

    /**
     * A message has not come to the person. Outbox calls it.
     *
     * @internal
     */
    public function undelivered(MessageRecord $message, Reason $reason): Outcome
    {
        return $this->storage->atomically($message->chat, function () use ($message, $reason): Outcome {
            $dialog = $this->storage->findDialog($message->dialogId);

            // a result has nobody to tell, and a passed question no longer matters
            if ($dialog?->state === null || $dialog->number !== $message->number) {
                return new Outcome(OutcomeStatus::Ignored, $message->dialogId);
            }

            $count = $dialog->undelivered + 1;
            $state = $this->states->make($dialog->state);
            $turn = $this->turnOf($dialog);
            $advance = $count > self::UNDELIVERED
                ? null
                : $this->machine->send($state, new Undelivered($reason, $count), $turn);

            return $this->keeper->save(
                $dialog,
                $advance ?? $this->machine->close($state, CloseReason::Undelivered, $turn),
                $state,
                undelivered: $count,
            );
        });
    }

    /**
     * The first time without the interpreter: most texts are clear. If one is not, all is rolled back, the interpreter
     * thinks while nobody waits for it, and the message is handled anew.
     */
    private function understand(Incoming $message): Outcome
    {
        try {
            return $this->storage->atomically($message->chat, fn (): Outcome => $this->handle($message, null));
        } catch (UnclearException $unclear) {
            $answer = $exception = null;

            try {
                $answer = $this->interpreter?->understand($unclear->question, $message->text() ?? '');
            } catch (Throwable $exception) {
                // a model that is down must not take the bot with it
            }

            $guess = new Guess($unclear->dialogId, $unclear->number, $answer);

            return $this->storage
                ->atomically($message->chat, fn (): Outcome => $this->handle($message, $guess))
                ->withException($exception);
        }
    }

    private function handle(Incoming $message, Guess|null $guess): Outcome
    {
        if (!$this->storage->remember($message->chat, $message->eventId, $this->clock->now())) {
            return new Outcome(OutcomeStatus::Duplicate);
        }

        if ($message->button !== null) {
            return $this->press($message, $message->button);
        }

        if ($message->album !== null
            && !$this->storage->remember($message->chat, 'album ' . $message->album, $this->clock->now())
        ) {
            return $this->hearRest($message);
        }

        $open = $this->invitation($message) ?? $this->router?->command($message);

        if ($open === null) {
            return $this->hear($message, $guess);
        }

        $this->journalWord($message);

        return $this->open($open, $message);
    }

    /**
     * The first message of the album has been answered. The rest are for a step that gathers files, and nobody else: to ask
     * again after each photo is to scold a person for what they have done right.
     */
    private function hearRest(Incoming $message): Outcome
    {
        $question = $message->replyTo === null ? null : $this->storage->findSent($message->chat, $message->replyTo);

        foreach ($this->storage->findActive($message->chat) as $dialog) {
            $isIts = $question === null ? $this->isRemembered($dialog, $message) : $question->dialogId === $dialog->id;

            if (!$isIts || $dialog->state === null || !$this->isOf($dialog, $message)) {
                continue;
            }

            $state = $this->states->make($dialog->state);
            $turn = $this->turn($dialog, $message);

            foreach ($message->parts as $part) {
                $advance = $part instanceof Text ? null : $this->machine->send($state, $part, $turn);

                if ($advance !== null) {
                    $this->journalAnswer($dialog, $this->states->nameOf($state->step()), $message);

                    return $this->take($dialog, $advance, $state, $message);
                }
            }

            break;
        }

        // the first one could be an answer to a step that is Sensitive, and nobody remembers it here
        $this->journal?->heard(new Heard($message->withoutParts(), isHidden: true));

        return new Outcome(OutcomeStatus::Ignored);
    }

    /**
     * A wrong or an old code is nothing: the message is then an ordinary one.
     */
    private function invitation(Incoming $message): Open|null
    {
        $invitation = $message->invitation === null
            ? null
            : $this->storage->takeInvitation(hash('sha256', $message->invitation), $this->clock->now());

        return $invitation === null
            ? null
            : new Open($this->states->makeStart($invitation->scenario, $invitation->start));
    }

    /**
     * What is no answer to any question.
     */
    private function journalWord(Incoming $message): void
    {
        $this->journal?->heard(new Heard(
            $message,
            user: $this->users?->userOf($message->chat, $message->person),
        ));
    }

    /**
     * @param string $asked the name of the step the person answers to: it may be not the one the dialog is at
     */
    private function journalAnswer(DialogRecord $dialog, string $asked, Incoming $message, string|null $chosen = null): void
    {
        if ($this->journal === null) {
            return;
        }

        $isHidden = $this->states->isSecret($asked);
        $this->journal->heard(new Heard(
            $isHidden ? $message->withoutParts() : $message,
            $dialog->id,
            $this->userOf($dialog, $message),
            $isHidden ? null : $chosen,
            $isHidden,
        ));
    }

    private function open(Open $open, Incoming $message): Outcome
    {
        $current = null;

        foreach ($open->mode === Mode::Beside ? [] : $this->storage->findActive($message->chat) as $dialog) {
            if ($this->isOf($dialog, $message)) {
                $current = $dialog;

                break;
            }
        }

        if ($open->mode === Mode::Replace) {
            $this->replace($current);
            $current = null;
        }

        return $this->begin(
            $message->chat,
            $open->start,
            $message->person,
            $this->users?->userOf($message->chat, $message->person),
            $message->language,
            $message,
            $current !== null && $this->isRemembered($current, $message) ? $current->id : null,
        );
    }

    /**
     * With those that wait for it: the person has gone to something else, and nothing must come back.
     */
    private function replace(DialogRecord|null $dialog): void
    {
        while ($dialog?->state !== null) {
            $this->keeper->close($dialog, CloseReason::Replaced);
            $dialog = $dialog->waiting === null ? null : $this->storage->findDialog($dialog->waiting);
        }
    }

    /**
     * @param string|null $waiting the id of the dialog that waits for the end of this one
     */
    private function begin(
        Chat $chat,
        object $start,
        string|null $person,
        string|null $user,
        string|null $language,
        Incoming|null $message,
        string|null $waiting,
    ): Outcome {
        $now = $this->clock->now();
        $id = bin2hex(random_bytes(16));
        $advance = $this->machine->start($start, new Turn($id, $chat, $person, $now, $message, $user, language: $language));

        return $this->keeper->save(
            new DialogRecord(
                $id,
                $chat,
                $person,
                $this->states->scenarioOf($start),
                0,
                null,
                null,
                $now,
                $now,
                user: $user,
                waiting: $waiting,
                language: $language,
            ),
            $advance,
            null,
            $message,
        );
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
            $this->journalWord($message);

            return new Outcome(OutcomeStatus::Ignored);
        }

        $option = Messages::make($question->content)->options[$number] ?? null;

        if ($option === null) {
            $this->journalWord($message);

            return new Outcome(OutcomeStatus::Ignored, $dialog->id);
        }

        if ($question->number !== $dialog->number) {
            return $this->answerPassed($dialog, $dialog->state, $question, $message, $option);
        }

        $state = $this->states->make($dialog->state);
        $this->journalAnswer($dialog, $question->name, $message, $option->label);
        $advance = $this->machine->press($state, $option, $this->turn($dialog, $message));

        return $this->take($dialog, $advance, $state, $message, $option);
    }

    private function hear(Incoming $message, Guess|null $guess): Outcome
    {
        $question = $message->replyTo === null ? null : $this->storage->findSent($message->chat, $message->replyTo);
        $dialog = $question === null ? null : $this->storage->findDialog($question->dialogId);

        if ($question !== null && $dialog !== null) {
            if (!$this->isOf($dialog, $message)) {
                // in a group: a word to a question of another is no answer to one's own
                $this->journalWord($message);

                return $this->other($message);
            }

            if ($dialog->result !== null) {
                // it is of that dialog, and not an answer to what goes on
                $this->journalAnswer($dialog, $question->name, $message);
                $open = $this->router?->reply($this->states->makeResult($dialog->result), $message);

                return $open === null ? $this->other($message) : $this->open($open, $message);
            }

            if ($dialog->state !== null) {
                return $question->number === $dialog->number
                    ? $this->answer($dialog, $dialog->state, $message, $guess)
                    : $this->answerPassed($dialog, $dialog->state, $question, $message, null);
            }
        }

        foreach ($this->storage->findActive($message->chat) as $active) {
            if ($active->state !== null && $this->isOf($active, $message) && $this->isRemembered($active, $message)) {
                return $this->answer($active, $active->state, $message, $guess);
            }
        }

        $this->journalWord($message);

        return $this->other($message);
    }

    private function other(Incoming $message): Outcome
    {
        $open = $this->router?->other($message);

        return $open === null ? new Outcome(OutcomeStatus::Ignored) : $this->open($open, $message);
    }

    /**
     * What a message of the person has led to.
     */
    private function take(
        DialogRecord $dialog,
        Advance $advance,
        State $before,
        Incoming $message,
        Option|null $chosen = null,
    ): Outcome {
        $dialog = $this->withUser($dialog, $message);

        if (!$advance->isPassed) {
            return $this->keeper->save($dialog, $advance, $before, $message, $chosen);
        }

        $open = $this->router?->other($message);

        if ($open === null) {
            $repeat = $this->machine->repeat($before, $this->turn($dialog, $message));

            return $this->keeper->save($dialog, $repeat, $before, $message);
        }

        // the scenario has asked to come back, whatever the router thinks
        return $this->begin(
            $message->chat,
            $open->start,
            $message->person,
            $this->users?->userOf($message->chat, $message->person),
            $message->language,
            $message,
            $dialog->id,
        );
    }

    private function answer(DialogRecord $dialog, string $json, Incoming $message, Guess|null $guess): Outcome
    {
        $state = $this->states->make($json);
        $text = $message->text() ?? '';
        $question = $this->interpreter === null
            ? null
            : $this->machine->unclearQuestion($state, $message->parts, $text, $this->turn($dialog, $message));

        if ($question !== null && $guess === null) {
            throw new UnclearException($dialog->id, $dialog->number, $question);
        }

        $this->journalAnswer($dialog, $this->states->nameOf($state->step()), $message);

        // while the interpreter was thinking, another question could be asked
        $understood = $question !== null && $guess->isFor($dialog->id, $dialog->number) === true
            && $this->machine->isAnswer($state, $guess->answer ?? '', $this->turn($dialog, $message)) ? $guess->answer : null;
        $turn = $this->turn($dialog, $message, $understood);
        $advance = $this->machine->receive(
            $state,
            $understood === null ? $message->parts : [new Text($understood)],
            $turn,
        );
        $option = Answers::findOption(trim($understood ?? $text), $this->machine->options($state->step(), $turn));

        return $this->take($dialog, $advance, $state, $message, $option);
    }

    /**
     * The scenario decides whether one may go back.
     *
     * @param Option|null $pressed as the person has seen it, when it was a button
     */
    private function answerPassed(
        DialogRecord $dialog,
        string $json,
        MessageRecord $question,
        Incoming $message,
        Option|null $pressed,
    ): Outcome {
        $state = $this->states->make($json);
        $this->journalAnswer($dialog, $question->name, $message, $pressed?->label);
        $step = $this->states->makeQuestion($question->source);

        if ($step === null) {
            return new Outcome(OutcomeStatus::Stale, $dialog->id);
        }

        $turn = $this->turn($dialog, $message);
        $text = $pressed->label ?? $message->text();
        $option = match (true) {
            $pressed !== null => $this->machine->findSeen($pressed, $step, $turn),
            $text !== null => Answers::findOption(trim($text), $this->machine->options($step, $turn)),
            default => null,
        };
        $answer = $option === null ? $text : Answers::fromOption($option);
        $advance = $this->machine->send($state, new Stale($step, $answer), $turn);

        return $advance === null
            ? new Outcome(OutcomeStatus::Stale, $dialog->id)
            : $this->take($dialog, $advance, $state, $message);
    }

    /**
     * @return Outcome|null null when it is not the time yet
     */
    private function remind(string $dialogId): Outcome|null
    {
        $chat = $this->storage->findDialog($dialogId)?->chat;

        return $chat === null ? null : $this->storage->atomically($chat, function () use ($dialogId): Outcome|null {
            $now = $this->clock->now();
            $dialog = $this->storage->findDialog($dialogId);

            // the person could answer before we have got the lock
            if ($dialog?->state === null || $dialog->remindAt === null || $dialog->remindAt > $now) {
                return null;
            }

            $state = $this->states->make($dialog->state);
            $time = $this->timeToRemind($dialog, $state->step(), $now);
            $advance = $time === null || $time > $now ? null : $this->machine->send(
                $state,
                new Silence($dialog->reminders + 1),
                $this->turnOf($dialog),
            );

            if ($advance === null) {
                $this->storage->setReminder($dialogId, $time === null || $time <= $now ? null : $time);

                return null;
            }

            return $this->keeper->save(
                $dialog,
                $advance,
                $state,
                reminders: $advance->isMoveFrom($state) ? 0 : $dialog->reminders + 1,
            );
        });
    }

    /**
     * The silence begins when the person sees the question, not when we have thought of it.
     */
    private function timeToRemind(DialogRecord $dialog, StepInterface $step, DateTimeImmutable $now): DateTimeImmutable|null
    {
        $questions = $this->storage->findQuestion($dialog->id, $dialog->number);
        $last = $questions[array_key_last($questions) ?? 0] ?? null;

        $interrupter = $this->interrupterOf($dialog);

        return match (true) {
            // the person talks to us, only of something else
            $interrupter !== null => Reminders::next($step, $dialog->reminders, $interrupter->askedAt),
            $last !== null && $last->finishedAt === null => Reminders::next($step, $dialog->reminders, $now),
            $dialog->reminders === 0 => Reminders::next($step, 0, $last->finishedAt ?? $dialog->askedAt),
            Reminders::next($step, $dialog->reminders, $now) === null => null,
            default => $dialog->remindAt,
        };
    }

    private function interrupterOf(DialogRecord $dialog): DialogRecord|null
    {
        foreach ($this->storage->findActive($dialog->chat) as $other) {
            if ($other->waiting === $dialog->id && $other->askedAt > $dialog->askedAt) {
                return $other;
            }
        }

        return null;
    }

    /**
     * It is the user of the one who writes: in a dialog of a whole chat they change.
     */
    private function userOf(DialogRecord $dialog, Incoming $message): string|null
    {
        return $this->users === null || ($dialog->person !== null && $dialog->user !== null)
            ? $dialog->user
            : $this->users->userOf($message->chat, $message->person);
    }

    private function withUser(DialogRecord $dialog, Incoming $message): DialogRecord
    {
        $user = $dialog->person === null ? $dialog->user : $this->userOf($dialog, $message);

        return $dialog->of($user, $this->languageOf($dialog, $message));
    }

    private function isRemembered(DialogRecord $dialog, Incoming $message): bool
    {
        return $dialog->askedAt > $message->sentAt->sub($this->idle);
    }

    /**
     * In a group there are others.
     */
    private function isOf(DialogRecord $dialog, Incoming $message): bool
    {
        return $dialog->person === null || $dialog->person === $message->person;
    }

    private function turn(DialogRecord $dialog, Incoming $message, string|null $understood = null): Turn
    {
        return new Turn(
            $dialog->id,
            $dialog->chat,
            $message->person,
            $this->clock->now(),
            $message,
            $this->userOf($dialog, $message),
            $understood,
            $this->languageOf($dialog, $message),
        );
    }

    /**
     * When it is not a person who moves the dialog.
     */
    private function turnOf(DialogRecord $dialog): Turn
    {
        return new Turn(
            $dialog->id,
            $dialog->chat,
            $dialog->person,
            $this->clock->now(),
            user: $dialog->user,
            language: $dialog->language,
        );
    }

    /**
     * A dialog of a whole group keeps the language it has begun with, whoever answers.
     */
    private function languageOf(DialogRecord $dialog, Incoming $message): string|null
    {
        return $dialog->person === null ? $dialog->language : $message->language ?? $dialog->language;
    }
}
