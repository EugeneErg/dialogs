<?php

declare(strict_types=1);

namespace Example\Tests;

use EugeneErg\Dialogs\Scenarios;
use EugeneErg\Dialogs\Testing\StepsPromises;
use Example\SignIn\SignInScenario;
use PHPUnit\Framework\TestCase;

/**
 * A new version of the bot must read the dialogs that people have begun with the previous one.
 *
 * @internal
 */
final class StepsTest extends TestCase
{
    use StepsPromises;

    protected function scenarios(): Scenarios
    {
        return new Scenarios([SignInScenario::class]);
    }

    protected function file(): string
    {
        return __DIR__ . '/steps.json';
    }
}
