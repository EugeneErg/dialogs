<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Survey;

use Closure;
use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Turn;

/**
 * Gathers words until "stop".
 */
#[Scenario('survey')]
final readonly class SurveyScenario
{
    /**
     * @param (Closure(string, Turn): void)|null $spy sees every word before it is taken
     */
    public function __construct(private Closure|null $spy = null)
    {
    }

    public function start(SurveyStart $start, Turn $turn): AskWord
    {
        ($this->spy ?? static fn () => null)('', $turn);

        return new AskWord();
    }

    public function word(AskWord $step, string $word, Turn $turn): AskWord|Words
    {
        ($this->spy ?? static fn () => null)($word, $turn);

        return $word === 'stop' ? new Words($step->words) : new AskWord([...$step->words, $word]);
    }
}
