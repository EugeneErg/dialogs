<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support\Pizza;

use EugeneErg\Dialogs\Scenario\StepInterface;

use function is_string;

final readonly class AskAddress implements StepInterface
{
    public function __construct(public string $size)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self(is_string($data['size']) ? $data['size'] : '');
    }

    public function jsonSerialize(): array
    {
        return ['size' => $this->size];
    }
}
