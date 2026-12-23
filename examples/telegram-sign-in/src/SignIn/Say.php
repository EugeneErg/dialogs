<?php

declare(strict_types=1);

namespace Example\SignIn;

use EugeneErg\Dialogs\Scenario\StepInterface;

use function is_string;

final readonly class Say implements StepInterface
{
    public function __construct(public Answer $answer)
    {
    }

    public static function fromArray(array $data): self
    {
        return new self(Answer::from(is_string($data['answer']) ? $data['answer'] : ''));
    }

    public function jsonSerialize(): array
    {
        return ['answer' => $this->answer->value];
    }
}
