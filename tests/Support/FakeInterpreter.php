<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Tests\Support;

use Closure;
use EugeneErg\Dialogs\Contracts\InterpreterInterface;
use EugeneErg\Dialogs\Question;

final class FakeInterpreter implements InterpreterInterface
{
    /**
     * @var list<array{Question, string}>
     */
    public array $asked = [];

    /**
     * @param Closure(string): (string|null) $understand
     */
    public function __construct(private readonly Closure $understand)
    {
    }

    public function understand(Question $question, string $text): string|null
    {
        $this->asked[] = [$question, $text];

        return ($this->understand)($text);
    }
}
