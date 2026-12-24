<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Detach;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Silence;

/**
 * One question to a user in all their channels: one answer is enough, and silence is one too.
 */
#[Scenario('detach')]
final readonly class DetachScenario
{
    public function __construct(private Detachments $detachments)
    {
    }

    public function start(DetachStart $start): AskDetach
    {
        return new AskDetach($start->detachment, $start->address);
    }

    public function answer(AskDetach $step, Answer $answer): Decided
    {
        return $this->decide($step, $answer === Answer::Detach);
    }

    public function silence(AskDetach $step, Silence $silence): Decided
    {
        return $this->decide($step, true);
    }

    /**
     * It was answered in another channel.
     */
    public function elsewhere(AskDetach $step, Decided $decided): Decided
    {
        return $decided;
    }

    private function decide(AskDetach $step, bool $isDetached): Decided
    {
        return new Decided($step->detachment, $this->detachments->decide($step->detachment, $isDetached));
    }
}
