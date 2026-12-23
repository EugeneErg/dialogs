<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Auths\Inbound\InboundCode;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Scenario\Ask;
use EugeneErg\Dialogs\Scenario\Finish;
use EugeneErg\Dialogs\Scenario\ScenarioInterface;
use EugeneErg\Dialogs\Scenario\Transition;
use EugeneErg\Dialogs\Scenario\Turn;

use function is_string;

/**
 * The bridge: the only class that knows both packages.
 */
final readonly class SignInScenario implements ScenarioInterface
{
    public function __construct(private InboundCode $codes)
    {
    }

    public static function steps(): array
    {
        return ['confirm' => AskConfirmation::class, 'say' => Say::class];
    }

    public function start(Chat $chat, array $context): Transition
    {
        $code = is_string($context['code'] ?? null) ? $context['code'] : '';
        $pending = $this->codes->find($code);

        return $pending === null
            ? $this->finish(Answer::Unknown)
            : new Ask(new AskConfirmation($code, $pending->origin ?? ''));
    }

    public function answer(Turn $turn): Transition
    {
        $step = $turn->step;

        if (!$step instanceof AskConfirmation) {
            return $this->finish(Answer::Unknown);
        }

        $sender = $turn->message->data['sender'] ?? null;

        return match ($turn->message->data['button'] ?? null) {
            'yes' => $this->finish(
                is_string($sender) && $this->codes->approve($step->code, new ChannelAddress($sender))
                    ? Answer::Approved
                    : Answer::Unknown,
            ),
            'no' => $this->finish(Answer::Declined),
            // a text is no consent: ask again
            default => new Ask($step),
        };
    }

    private function finish(Answer $answer): Finish
    {
        return new Finish(['answer' => $answer->value], new Say($answer));
    }
}
