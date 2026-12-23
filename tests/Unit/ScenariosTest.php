<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Unit;

use EugeneErg\Dialogs\Exceptions\UnknownScenarioException;
use EugeneErg\Dialogs\Exceptions\UnknownStepException;
use EugeneErg\Dialogs\Scenario\Scenarios;
use EugeneErg\Dialogs\Tests\Support\Pizza\AskSize;
use EugeneErg\Dialogs\Tests\Support\Pizza\SupportScenario;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class ScenariosTest extends TestCase
{
    #[Test]
    public function anUnknownScenarioIsAnError(): void
    {
        $this->expectException(UnknownScenarioException::class);
        $this->scenarios()->get('pizza');
    }

    #[Test]
    public function aStepMissingInTheScenarioIsNotStored(): void
    {
        $this->expectException(UnknownStepException::class);
        $this->scenarios()->stepName('support', new AskSize());
    }

    #[Test]
    public function aStepRemovedFromTheScenarioIsAnError(): void
    {
        $this->expectException(UnknownStepException::class);
        $this->scenarios()->makeStep('support', 'removed', []);
    }

    private function scenarios(): Scenarios
    {
        return new Scenarios(['support' => new SupportScenario()]);
    }
}
