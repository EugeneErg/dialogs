<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Auths\Inbound\InboundCode;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Turn;

/**
 * The bridge: the only class that knows both packages.
 */
#[Scenario('sign-in')]
final readonly class SignInScenario
{
    public function __construct(
        private InboundCode $codes,
        private string $site,
    ) {
    }

    public function start(Confirm $start): Answered|AskConsent
    {
        $pending = $this->codes->find($start->code);

        return $pending === null
            ? new Answered(Answer::Unknown)
            : new AskConsent($start->code, $this->site, $pending->origin ?? 'an unknown place');
    }

    /**
     * It is the person who has pressed the button that signs in, whoever the chat belongs to.
     */
    public function answer(AskConsent $step, Consent $consent, Turn $turn): Answered
    {
        return new Answered(match (true) {
            $consent === Consent::No => Answer::Declined,
            $turn->person !== null && $this->codes->approve($step->code, new ChannelAddress($turn->person)) => Answer::Approved,
            default => Answer::Unknown,
        });
    }

    public function silence(AskConsent $step, Silence $silence): Answered
    {
        return new Answered(Answer::Unknown);
    }
}
