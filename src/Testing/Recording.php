<?php

declare(strict_types=1);

namespace EugeneErg\Dialogs\Testing;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use Throwable;

use function sprintf;

/**
 * How a rehearsal has gone.
 */
final readonly class Recording
{
    /**
     * @param list<Line> $lines
     * @param ResultInterface|null $result null when it has not come to an end
     * @param string|null $stuckAt the name of the step where the player has left, or was asked the same again and again
     * @param Throwable|null $exception of the scenario
     */
    public function __construct(
        public array $lines,
        public ResultInterface|null $result,
        public string|null $stuckAt,
        public Throwable|null $exception,
    ) {
    }

    /**
     * To be read by a person.
     */
    public function toText(): string
    {
        return implode("\n", array_map(
            static fn (Line $line): string => ($line->isPerson ? '— ' : '') . $line->text,
            $this->lines,
        ));
    }

    /**
     * The same way by Talk: the player answers in another way every time, and what it has found must stay found.
     */
    public function toTest(): string
    {
        $code = '$talk';

        foreach ($this->lines as $line) {
            if ($line->isPerson) {
                $code .= sprintf("\n    ->say('%s')", addcslashes($line->text, "'\\"));
            }
        }

        return $code . ';';
    }
}
