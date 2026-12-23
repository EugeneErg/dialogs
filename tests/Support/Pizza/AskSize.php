<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Scenario\StepInterface;

final readonly class AskSize implements StepInterface
{
    public function __construct(public bool $again = false)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self($data['again'] === true);
    }

    public function jsonSerialize(): array
    {
        return ['again' => $this->again];
    }
}
