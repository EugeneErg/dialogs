<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

use DateInterval;
use DateTimeImmutable;
use EugeneErg\Dialogs\Exceptions\TooManySwitchesException;
use EugeneErg\Dialogs\Outbox\OutgoingMessage;
use EugeneErg\Dialogs\Scenario\Ask;
use EugeneErg\Dialogs\Scenario\Finish;
use EugeneErg\Dialogs\Scenario\Scenarios;
use EugeneErg\Dialogs\Scenario\StepInterface;
use EugeneErg\Dialogs\Scenario\SwitchTo;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;
use EugeneErg\Dialogs\Storage\DialogStorageInterface;
use LogicException;
use Psr\Clock\ClockInterface;

use function count;
use function sprintf;

/**
 * Carries dialogs on. It sends nothing itself: what is to be said is saved together with the dialog, and Outbox sends it.
 */
final readonly class Engine
{
    private const int MAX_SWITCHES = 10;

    /**
     * @param DateInterval $idle after this time without an answer a dialog no longer takes the messages of the chat, so
     *                           that a "hello" next month is not an answer to a forgotten question. A reply to the
     *                           question itself still goes to it
     */
    public function __construct(
        private Scenarios $scenarios,
        private DialogStorageInterface $storage,
        private RouterInterface $router,
        private ClockInterface $clock,
        private DateInterval $idle = new DateInterval('P1D'),
    ) {
    }

    /**
     * Starts a dialog on our side, without a message of the person.
     */
    public function start(Chat $chat, Start $start): Outcome
    {
        return $this->storage->atomically($chat, fn (): Outcome => $this->begin($chat, $start, null));
    }

    public function receive(IncomingMessage $message): Outcome
    {
        return $this->storage->atomically($message->chat, fn (): Outcome => $this->handle($message));
    }

    private function handle(IncomingMessage $message): Outcome
    {
        if (!$this->storage->remember($message->chat, $message->id, $this->clock->now())) {
            return new Outcome(OutcomeStatus::Duplicate);
        }

        $command = $this->router->command($message);

        if ($command !== null) {
            return $this->begin($message->chat, $command, $message);
        }

        [$dialog, $answered] = $this->findDialog($message);

        if ($dialog !== null) {
            return $this->continue($dialog, $answered, $message);
        }

        $fallback = $this->router->fallback($message);

        return $fallback === null
            ? new Outcome(OutcomeStatus::Ignored)
            : $this->begin($message->chat, $fallback, $message);
    }

    /**
     * The dialog a message goes to: that of the message it replies to, else the last one that is not forgotten.
     *
     * @return array{Dialog|null, OutgoingMessage|null} and the message it replies to, when it is of this dialog
     */
    private function findDialog(IncomingMessage $message): array
    {
        $answered = $message->replyTo === null
            ? null
            : $this->storage->findSent($message->chat, $message->replyTo);
        $dialog = $answered === null ? null : $this->storage->findDialog($answered->dialogId);

        if ($dialog?->status === DialogStatus::Active) {
            return [$dialog, $answered];
        }

        $last = $this->storage->findActive($message->chat)[0] ?? null;

        return $last !== null && $last->updatedAt > $this->clock->now()->sub($this->idle)
            ? [$last, null]
            : [null, null];
    }

    private function begin(Chat $chat, Start $start, IncomingMessage|null $message): Outcome
    {
        $now = $this->clock->now();

        if (!$start->parallel) {
            foreach ($this->storage->findActive($chat) as $dialog) {
                $this->storage->saveDialog($dialog->cancel($now));
            }
        }

        $dialog = $this->create($chat, $start->scenario, $start->context, $now);

        return $this->go(
            $dialog,
            $this->scenarios->get($start->scenario)->start($chat, $start->context),
            $message,
        );
    }

    private function continue(Dialog $dialog, OutgoingMessage|null $answered, IncomingMessage $message): Outcome
    {
        $question = $dialog->question === null ? null : $this->storage->findOutgoing($dialog->question);

        if ($question === null) {
            throw new LogicException(sprintf('The question of the dialog "%s" is lost.', $dialog->id));
        }

        $answered ??= $question;
        $turn = new Turn(
            message: $message,
            step: $this->makeStep($answered),
            isCurrent: $answered->id === $question->id,
            current: $this->makeStep($question),
            context: $dialog->context,
        );

        return $this->go($dialog, $this->scenarios->get($dialog->scenario)->answer($turn), $message);
    }

    /**
     * Makes the transition, and those of the scenarios it switches to.
     */
    private function go(Dialog $dialog, Transition $transition, IncomingMessage|null $message): Outcome
    {
        $path = [$dialog->scenario];
        $now = $this->clock->now();

        while ($transition instanceof SwitchTo) {
            if (count($path) > self::MAX_SWITCHES) {
                throw new TooManySwitchesException($path);
            }

            $this->storage->saveDialog($dialog->switch($now));
            $path[] = $transition->scenario;
            $dialog = $this->create($dialog->chat, $transition->scenario, $transition->context, $now);
            $transition = $this->scenarios->get($dialog->scenario)->start($dialog->chat, $dialog->context);
        }

        if ($transition instanceof Ask) {
            $question = $this->say($dialog, $transition->step, $transition->asReply ? $message : null, $now);
            $dialog = $dialog->ask($question, $now);
            $this->storage->saveDialog($dialog);

            return new Outcome(OutcomeStatus::Asked, $dialog);
        }

        if ($transition instanceof Finish) {
            if ($transition->farewell !== null) {
                $this->say($dialog, $transition->farewell, $transition->asReply ? $message : null, $now);
            }

            $dialog = $dialog->finish($transition->result, $now);
            $this->storage->saveDialog($dialog);

            return new Outcome(OutcomeStatus::Finished, $dialog);
        }

        throw new LogicException('A transition is Ask, Finish or SwitchTo, not ' . $transition::class . '.');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function create(Chat $chat, string $scenario, array $context, DateTimeImmutable $now): Dialog
    {
        return new Dialog($this->newId(), $chat, $scenario, $context, $now, $now);
    }

    /**
     * @return string the id of the outgoing message
     */
    private function say(Dialog $dialog, StepInterface $step, IncomingMessage|null $replyTo, DateTimeImmutable $now): string
    {
        $id = $this->newId();
        $this->storage->addOutgoing(new OutgoingMessage(
            id: $id,
            chat: $dialog->chat,
            dialogId: $dialog->id,
            scenario: $dialog->scenario,
            step: $this->scenarios->stepName($dialog->scenario, $step),
            data: $step->jsonSerialize(),
            replyTo: $replyTo?->id,
            createdAt: $now,
        ));

        return $id;
    }

    private function makeStep(OutgoingMessage $message): StepInterface
    {
        return $this->scenarios->makeStep($message->scenario, $message->step, $message->data);
    }

    private function newId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
