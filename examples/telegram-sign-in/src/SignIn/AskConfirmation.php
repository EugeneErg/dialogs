<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Scenario\StepInterface;

use function is_string;

final readonly class AskConfirmation implements StepInterface
{
    public function __construct(
        public string $code,
        public string $origin,
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            is_string($data['code']) ? $data['code'] : '',
            is_string($data['origin']) ? $data['origin'] : '',
        );
    }

    public function jsonSerialize(): array
    {
        return ['code' => $this->code, 'origin' => $this->origin];
    }
}
