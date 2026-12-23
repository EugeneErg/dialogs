<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Scenario\StepInterface;

final readonly class Bye implements StepInterface
{
    public static function fromArray(array $data): self
    {
        return new self();
    }

    public function jsonSerialize(): array
    {
        return [];
    }
}
