<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs;

/**
 * What is asked of a person, for one who helps them to answer.
 */
final readonly class Question
{
    /**
     * @param string $step the name of the step
     * @param string $text what the person sees
     * @param list<string> $labels the answers to choose from
     * @param array<string, mixed> $schema JSON Schema of an answer
     */
    public function __construct(
        public string $step,
        public string $text,
        public array $labels,
        public array $schema,
    ) {
    }
}
